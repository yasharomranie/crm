<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\ManagementDirectiveStatus as Status;
use App\Models\ManagementDirective;
use App\Models\User;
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

    public function receive(User $actor, ManagementDirective $directive): ManagementDirective
    {
        return $this->act($actor, $directive, function ($record) use ($actor): void {
            $this->executor($actor, $record);
            abort_unless($record->status === Status::Issued, 409);
            $record->forceFill(['status' => Status::Received, 'received_at' => now()])->save();
            $this->event($actor, $record, 'received');
        });
    }

    public function start(User $actor, ManagementDirective $directive): ManagementDirective
    {
        return $this->act($actor, $directive, function ($record) use ($actor): void {
            $this->executor($actor, $record);
            abort_unless(in_array($record->status, [Status::Received, Status::Returned, Status::Blocked], true), 409);
            $record->forceFill(['status' => Status::InProgress])->save();
            $this->event($actor, $record, 'started');
        });
    }

    public function report(User $actor, ManagementDirective $directive, string $note, int $progress, bool $blocked = false): ManagementDirective
    {
        $input = Validator::make(compact('note', 'progress'), [
            'note' => ['required','string','max:12000'], 'progress' => ['required','integer','min:0','max:99'],
        ])->validate();

        return $this->act($actor, $directive, function ($record) use ($actor, $input, $blocked): void {
            $this->executor($actor, $record);
            abort_unless(in_array($record->status, [Status::InProgress, Status::Blocked, Status::Returned], true), 409);
            $record->forceFill(['status' => $blocked ? Status::Blocked : Status::InProgress, 'progress' => $input['progress']])->save();
            $this->event($actor, $record, $blocked ? 'blocker_reported' : 'progress_reported', $input['note'], ['progress' => $input['progress']]);
        });
    }

    public function submit(User $actor, ManagementDirective $directive, string $note): ManagementDirective
    {
        $input = Validator::make(compact('note'), ['note' => ['required','string','max:12000']])->validate();
        return $this->act($actor, $directive, function ($record) use ($actor, $input): void {
            $this->executor($actor, $record);
            abort_unless(in_array($record->status, [Status::InProgress, Status::Returned], true), 409);
            $record->forceFill(['status' => Status::AwaitingReview,'progress' => 100,'submitted_at' => now()])->save();
            $this->event($actor, $record, 'submitted_for_review', $input['note']);
        });
    }

    public function requestExtension(User $actor, ManagementDirective $directive, string $dueAt, string $note): ManagementDirective
    {
        $input = Validator::make(compact('dueAt','note'), [
            'dueAt'=>['required','date','after:now'],'note'=>['required','string','max:4000'],
        ])->validate();
        return $this->act($actor, $directive, function ($record) use ($actor, $input): void {
            $this->executor($actor, $record);
            abort_unless(in_array($record->status,[Status::Issued,Status::Received,Status::InProgress,Status::Blocked,Status::Returned],true),409);
            $this->event($actor,$record,'extension_requested',$input['note'],['requested_due_at'=>$input['dueAt']]);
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

    public function review(User $actor, ManagementDirective $directive, bool $close, string $note): ManagementDirective
    {
        $input = Validator::make(compact('note'), ['note' => ['required','string','max:12000']])->validate();
        return $this->act($actor, $directive, function ($record) use ($actor, $close, $input): void {
            $member = $this->access->membership($actor,(int)$record->company_id);
            $issuer = $member && $member->role->canIssue() && $member->role === $record->issuer_role && (int)$record->issued_by === (int)$actor->id;
            $supervisor = $member && $member->role->canIssue() && (int)$record->supervisor_id === (int)$actor->id;
            abort_unless($close ? $issuer : ($issuer || $supervisor),403);
            abort_unless($record->status === Status::AwaitingReview,409);
            if ($close) {
                abort_unless($this->access->canClose($actor,$record),403);
                $record->forceFill(['status'=>Status::Closed,'closed_at'=>now(),'progress'=>100])->save();
            } else {
                $record->forceFill(['status'=>Status::Returned,'progress'=>min($record->progress,99)])->save();
            }
            $this->event($actor,$record,$close ? 'closed' : 'returned_for_correction',$input['note']);
        });
    }
}
