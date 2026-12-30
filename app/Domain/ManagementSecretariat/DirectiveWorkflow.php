<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\ManagementDirectiveStatus as Status;
use App\Models\ManagementDirective;
use App\Models\User;
use App\Models\SecretariatAgendaEntry;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class DirectiveWorkflow
{
    public function __construct(private readonly DirectiveAccess $access) {}

    /** One locking boundary for every operational status change. */
    private function act(User $actor, ManagementDirective $directive, callable $action): ManagementDirective
    {
        return DB::transaction(function () use ($actor, $directive, $action): ManagementDirective {
            $record = ManagementDirective::whereKey($directive->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->canView($actor, $record), 403);
            $action($record);
            return $record->fresh();
        });
    }

    private function executor(User $actor, ManagementDirective $record): void
    {
        abort_unless((int) $record->assigned_to === (int) $actor->id && $this->access->membership($actor, (int) $record->company_id), 403);
    }

    private function event(User $actor, ManagementDirective $record, string $kind, ?string $note = null, array $metadata = []): void
    {
        $record->events()->create(['actor_id' => $actor->id, 'event_type' => $kind, 'note' => $note, 'metadata' => $metadata, 'occurred_at' => now()]);
    }

    public function receive(User $actor, ManagementDirective $directive, ?string $agentOperationId = null): ManagementDirective
    {
        abort_unless($agentOperationId===null || \Illuminate\Support\Str::isUuid($agentOperationId),422);
        return $this->act($actor, $directive, function ($record) use ($actor, $agentOperationId): void {
            $this->executor($actor, $record);
            abort_unless($record->status === Status::Issued, 409);
            $record->forceFill(['status' => Status::Received, 'received_at' => now()])->save();
            $this->event($actor, $record, 'received', null, $agentOperationId ? ['agent_operation_id'=>$agentOperationId] : []);
        });
    }

    public function start(User $actor, ManagementDirective $directive, ?string $agentOperationId = null): ManagementDirective
    {
        abort_unless($agentOperationId===null || \Illuminate\Support\Str::isUuid($agentOperationId),422);
        return $this->act($actor, $directive, function ($record) use ($actor, $agentOperationId): void {
            $this->executor($actor, $record);
            abort_unless(in_array($record->status, [Status::Received, Status::Returned, Status::Blocked], true), 409);
            $record->forceFill(['status' => Status::InProgress])->save();
            $this->event($actor, $record, 'started', null, $agentOperationId ? ['agent_operation_id'=>$agentOperationId] : []);
        });
    }

    public function report(User $actor, ManagementDirective $directive, string $note, int $progress, bool $blocked = false, ?string $agentOperationId = null): ManagementDirective
    {
        abort_unless($agentOperationId===null || \Illuminate\Support\Str::isUuid($agentOperationId),422);
        $input = Validator::make(compact('note', 'progress'), [
            'note' => ['required','string','max:12000'], 'progress' => ['required','integer','min:0','max:99'],
        ])->validate();

        return $this->act($actor, $directive, function ($record) use ($actor, $input, $blocked, $agentOperationId): void {
            $this->executor($actor, $record);
            abort_unless(in_array($record->status, [Status::InProgress, Status::Blocked, Status::Returned], true), 409);
            $record->forceFill(['status' => $blocked ? Status::Blocked : Status::InProgress, 'progress' => $input['progress']])->save();
            $this->event($actor, $record, $blocked ? 'blocker_reported' : 'progress_reported', $input['note'], ['progress' => $input['progress']] + ($agentOperationId?['agent_operation_id'=>$agentOperationId]:[]));
        });
    }

    public function submit(User $actor, ManagementDirective $directive, string $note, ?string $agentOperationId = null): ManagementDirective
    {
        abort_unless($agentOperationId===null || \Illuminate\Support\Str::isUuid($agentOperationId),422);
        $input = Validator::make(compact('note'), ['note' => ['required','string','max:12000']])->validate();
        return $this->act($actor, $directive, function ($record) use ($actor, $input, $agentOperationId): void {
            $this->executor($actor, $record);
            abort_unless(in_array($record->status, [Status::InProgress, Status::Returned], true), 409);
            app(DirectiveTaskLink::class)->requireCompletion($record);
            if ($record->items()->whereNull('completed_at')->exists()) {
                throw ValidationException::withMessages(['note'=>'ابتدا چک‌لیست و زیرکارهای باز را تکمیل کنید.']);
            }
            $record->forceFill(['status' => Status::AwaitingReview,'progress' => 100,'submitted_at' => now()])->save();
            $this->event($actor, $record, 'submitted_for_review', $input['note'], $agentOperationId ? ['agent_operation_id'=>$agentOperationId] : []);
        });
    }

    public function requestExtension(User $actor, ManagementDirective $directive, string $dueAt, string $note, ?string $agentOperationId = null): ManagementDirective
    {
        abort_unless($agentOperationId===null || \Illuminate\Support\Str::isUuid($agentOperationId),422);
        $input = Validator::make(compact('dueAt','note'), [
            'dueAt'=>['required','date','after:now'],'note'=>['required','string','max:4000'],
        ])->validate();
        return $this->act($actor, $directive, function ($record) use ($actor, $input, $agentOperationId): void {
            $this->executor($actor, $record);
            abort_unless(in_array($record->status,[Status::Issued,Status::Received,Status::InProgress,Status::Blocked,Status::Returned],true),409);
            $this->event($actor,$record,'extension_requested',$input['note'],['requested_due_at'=>$input['dueAt']]+($agentOperationId?['agent_operation_id'=>$agentOperationId]:[]));
        });
    }

    public const EXTENSION_EVENTS=['extension_requested','due_changed','extension_rejected','reassigned','reopened','returned_for_correction','submitted_for_review','issued','commission_decision'];

    public function pendingExtension(ManagementDirective $record,bool $lock=false): ?\App\Models\ManagementDirectiveEvent
    {
        $query=$record->events()->whereIn('event_type',self::EXTENSION_EVENTS)->latest('id');
        if($lock) $query->lockForUpdate();
        $event=$query->first();
        return $event?->event_type==='extension_requested'?$event:null;
    }

    /** Decide the exact latest request. A rejection records the decision without changing the deadline. */
    public function decideExtension(User $actor,ManagementDirective $directive,int $requestId,bool $approve,string $note,?string $agentOperationId=null): ManagementDirective
    {
        abort_unless($agentOperationId===null||\Illuminate\Support\Str::isUuid($agentOperationId),422);
        Validator::make(compact('note'),['note'=>'required|string|max:4000'])->validate();
        return $this->act($actor,$directive,function($record)use($actor,$requestId,$approve,$note,$agentOperationId): void {
            $this->issuer($actor,$record);
            abort_unless(in_array($record->status,[Status::Issued,Status::Received,Status::InProgress,Status::Blocked,Status::Returned],true),409);
            $request=$this->pendingExtension($record,true);
            if(!$request||(int)$request->id!==$requestId||(int)$request->actor_id!==(int)$record->assigned_to) {
                throw ValidationException::withMessages(['question'=>'درخواست تمدید تغییر کرده یا دیگر در انتظار تصمیم نیست.']);
            }
            $metadata=['request_event_id'=>$requestId]+($agentOperationId?['agent_operation_id'=>$agentOperationId]:[]);
            if($approve) {
                $requested=$request->metadata['requested_due_at']??null;
                try {$date=is_string($requested)?\Illuminate\Support\Carbon::parse($requested):null;} catch(\Throwable){$date=null;}
                if(!$date||!$date->isFuture()||($record->due_at&&$date->lte($record->due_at))) {
                    throw ValidationException::withMessages(['question'=>'مهلت درخواست دیگر معتبر نیست؛ درخواست تازه ضرورت دارد.']);
                }
                $before=$record->due_at?->toIso8601String();
                $record->forceFill(['due_at'=>$date])->save();
                $this->event($actor,$record,'due_changed',$note,$metadata+['previous_due_at'=>$before,'due_at'=>$record->due_at?->toIso8601String(),'extension_decision'=>'approved']);
            } else {
                $this->event($actor,$record,'extension_rejected',$note,$metadata);
            }
        });
    }

    public function changeDueDate(User $actor, ManagementDirective $directive, string $dueAt, string $note): ManagementDirective
    {
        $input = Validator::make(compact('dueAt','note'), [
            'dueAt'=>['required','date','after:now'],'note'=>['required','string','max:4000'],
        ])->validate();
        return $this->act($actor,$directive,function ($record) use ($actor,$input): void {
            $member = $this->access->membership($actor,(int)$record->company_id);
            abort_unless((int)$record->issued_by === (int)$actor->id && $member?->role === $record->issuer_role && $member->role->canIssue(),403);
            abort_unless(! $record->status->isTerminal() && $record->status !== Status::Draft,409);
            $before = $record->due_at?->toIso8601String();
            $record->forceFill(['due_at'=>$input['dueAt']])->save();
            $this->event($actor,$record,'due_changed',$input['note'],['previous_due_at'=>$before,'due_at'=>$record->due_at?->toIso8601String()]);
        });
    }

    private function issuer(User $actor, ManagementDirective $record): void
    {
        $member = $this->access->membership($actor, (int) $record->company_id);
        abort_unless($member && $member->role->canIssue() && $member->role === $record->issuer_role
            && (int) $record->issued_by === (int) $actor->id, 403);
    }

    private function assignable(ManagementDirective $record, int $target): void
    {
        $user=User::whereKey($target)->where('is_active',true)->first();
        if (! $user || (int)$record->issued_by === $target || ! $this->access->membership($user,(int)$record->company_id)) {
            throw ValidationException::withMessages(['target'=>'مسئول فعال دیگری در همین سازمان انتخاب کنید.']);
        }
    }

    public function issueDraft(User $actor, ManagementDirective $directive, int $target, string $dueAt): ManagementDirective
    {
        Validator::make(compact('dueAt'),['dueAt'=>'required|date|after:now'])->validate();
        return $this->act($actor,$directive,function ($record) use ($actor,$target,$dueAt): void {
            $this->issuer($actor,$record);
            abort_unless($record->status === Status::Draft,409);
            $this->assignable($record,$target);
            $record->forceFill(['status'=>Status::Issued,'assigned_to'=>$target,'due_at'=>$dueAt,'issued_at'=>now()])->save();
            $this->event($actor,$record,'issued');
        });
    }

    public function reassign(User $actor, ManagementDirective $directive, int $target, string $note, ?string $agentOperationId = null): ManagementDirective
    {
        abort_unless($agentOperationId===null||\Illuminate\Support\Str::isUuid($agentOperationId),422);
        Validator::make(compact('note'),['note'=>'required|string|max:4000'])->validate();
        return $this->act($actor,$directive,function ($record) use ($actor,$target,$note,$agentOperationId): void {
            $member=$this->access->membership($actor,(int)$record->company_id);
            abort_unless($member?->role->canIssue() && ((int)$record->issued_by === (int)$actor->id || (int)$record->supervisor_id === (int)$actor->id),403);
            abort_unless(in_array($record->status,[Status::Issued,Status::Received,Status::InProgress,Status::Blocked,Status::Returned],true),409);
            $this->assignable($record,$target);
            $before=$record->assigned_to;
            if ((int)$before === $target) { return; }
            $record->forceFill(['assigned_to'=>$target,'status'=>Status::Issued,'received_at'=>null,'submitted_at'=>null])->save();
            $this->event($actor,$record,'reassigned',$note,['from'=>$before,'to'=>$target]+($agentOperationId?['agent_operation_id'=>$agentOperationId]:[]));
        });
    }

    public function cancel(User $actor, ManagementDirective $directive, string $note): ManagementDirective
    {
        Validator::make(compact('note'),['note'=>'required|string|max:4000'])->validate();
        return $this->act($actor,$directive,function ($record) use ($actor,$note): void {
            $this->issuer($actor,$record);
            abort_unless(! $record->status->isTerminal(),409);
            foreach (SecretariatAgendaEntry::where('directive_id',$record->id)->whereNotNull('active_key')->lockForUpdate()->get() as $entry) {
                $entry->forceFill(['state'=>'cancelled_directive','active_key'=>null,'finalized_at'=>now()])->save();
            }
            $record->forceFill(['status'=>Status::Cancelled,'closed_at'=>now()])->save();
            $this->event($actor,$record,'cancelled',$note);
        });
    }

    public function reopen(User $actor, ManagementDirective $directive, string $dueAt, string $note): ManagementDirective
    {
        Validator::make(compact('dueAt','note'),['dueAt'=>'required|date|after:now','note'=>'required|string|max:4000'])->validate();
        return $this->act($actor,$directive,function ($record) use ($actor,$dueAt,$note): void {
            $this->issuer($actor,$record);
            abort_unless($record->status->isTerminal(),409);
            if ($record->assigned_to) {
                $this->assignable($record,(int)$record->assigned_to);
                $record->forceFill(['status'=>Status::Issued,'due_at'=>$dueAt,'progress'=>min($record->progress,99),'closed_at'=>null,'received_at'=>null,'submitted_at'=>null])->save();
            } else {
                $record->forceFill(['status'=>Status::Draft,'closed_at'=>null,'due_at'=>$dueAt,'progress'=>0])->save();
            }
            $this->event($actor,$record,'reopened',$note);
        });
    }

    public function review(User $actor, ManagementDirective $directive, bool $close, string $note, ?string $agentOperationId = null): ManagementDirective
    {
        abort_unless($agentOperationId===null || \Illuminate\Support\Str::isUuid($agentOperationId),422);
        $input = Validator::make(compact('note'), ['note' => ['required','string','max:12000']])->validate();
        return $this->act($actor, $directive, function ($record) use ($actor, $close, $input, $agentOperationId): void {
            $member = $this->access->membership($actor,(int)$record->company_id);
            $issuer = $member && $member->role->canIssue() && $member->role === $record->issuer_role && (int)$record->issued_by === (int)$actor->id;
            $supervisor = $member && $member->role->canIssue() && (int)$record->supervisor_id === (int)$actor->id;
            abort_unless($close ? $issuer : ($issuer || $supervisor),403);
            abort_unless($record->status === Status::AwaitingReview,409);
            if ($close) {
                abort_unless($this->access->canClose($actor,$record),403);
                app(DirectiveTaskLink::class)->requireCompletion($record);
                $record->forceFill(['status'=>Status::Closed,'closed_at'=>now(),'progress'=>100])->save();
            } else {
                $record->forceFill(['status'=>Status::Returned,'progress'=>min($record->progress,99)])->save();
            }
            $this->event($actor,$record,$close ? 'closed' : 'returned_for_correction',$input['note'],$agentOperationId ? ['agent_operation_id'=>$agentOperationId] : []);
        });
    }
}
