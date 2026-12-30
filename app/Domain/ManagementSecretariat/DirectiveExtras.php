<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\ManagementDirectiveStatus as Status;
use App\Models\ManagementDirective;
use App\Models\ManagementDirectiveAttachment;
use App\Models\ManagementDirectiveItem;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

final class DirectiveExtras
{
    public function __construct(private readonly DirectiveAccess $access) {}

    private function canManage(User $actor, ManagementDirective $record): bool
    {
        $member=$this->access->membership($actor,(int)$record->company_id);
        return (bool)($member?->role->canIssue()
            && ((int)$record->issued_by === (int)$actor->id || (int)$record->supervisor_id === (int)$actor->id));
    }

    public function addWorkItem(User $actor, ManagementDirective $directive, array $input): ManagementDirectiveItem
    {
        $data=Validator::make($input,[
            'title'=>['required','string','max:191'],'kind'=>['required',Rule::in(['checklist','subtask'])],
            'assigned_to'=>['required_if:kind,subtask','nullable','integer'],'due_at'=>['required_if:kind,subtask','nullable','date','after:now'],
        ])->validate();
        return DB::transaction(function () use ($actor,$directive,$data): ManagementDirectiveItem {
            $record=ManagementDirective::whereKey($directive->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->canView($actor,$record) && $this->canManage($actor,$record),403);
            abort_unless(! $record->status->isTerminal() && $record->status !== Status::AwaitingReview,409);
            if ($data['kind']==='subtask') {
                $user=User::whereKey($data['assigned_to'])->where('is_active',true)->first();
                if (! $user || ! $this->access->membership($user,(int)$record->company_id)) {
                    throw ValidationException::withMessages(['assigned_to'=>'مسئول زیرکار باید عضو فعال همین سازمان باشد.']);
                }
                if ($record->status === Status::Draft || $record->status === Status::AwaitingCommission) {
                    throw ValidationException::withMessages(['kind'=>'ابتدا دستور اجرایی صادر شود.']);
                }
            }
            $item=ManagementDirectiveItem::forceCreate([
                'directive_id'=>$record->id,'created_by'=>$actor->id,'kind'=>$data['kind'],'title'=>$data['title'],
                'assigned_to'=>$data['kind']==='subtask' ? $data['assigned_to'] : null,
                'due_at'=>$data['kind']==='subtask' ? $data['due_at'] : null,
            ]);
            $record->events()->create(['actor_id'=>$actor->id,'event_type'=>'work_item_added','occurred_at'=>now(),'metadata'=>['item_id'=>$item->id,'kind'=>$item->kind]]);
            return $item;
        });
    }

    /** Child-only workers see only the title/due/result of explicitly delegated subtask. */
    public function mySubtasks(User $actor): Builder
    {
        $query=ManagementDirectiveItem::query()->where('assigned_to',$actor->id)->where('kind','subtask');
        if (! $actor->is_active) { return $query->whereRaw('1 = 0'); }
        $companies=SecretariatMembership::where('user_id',$actor->id)->where('is_active',true)->pluck('company_id');
        return $query->whereHas('directive',fn($q)=>$q->whereIn('company_id',$companies)
            ->whereNotIn('status',[Status::Draft->value,Status::Closed->value,Status::Cancelled->value]));
    }

    public function completeWorkItem(User $actor, int $itemId, string $note=''): void
    {
        Validator::make(['note'=>$note],['note'=>['nullable','string','max:4000']])->validate();
        DB::transaction(function () use ($actor,$itemId,$note): void {
            $initial=ManagementDirectiveItem::findOrFail($itemId);
            $record=ManagementDirective::whereKey($initial->directive_id)->lockForUpdate()->firstOrFail();
            $item=ManagementDirectiveItem::whereKey($itemId)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->membership($actor,(int)$record->company_id),403);
            if ($item->kind === 'subtask') {
                abort_unless((int)$item->assigned_to === (int)$actor->id,403);
                Validator::make(['note'=>$note],['note'=>'required|string|max:4000'])->validate();
            } else {
                abort_unless($this->access->canView($actor,$record) && (int)$record->assigned_to === (int)$actor->id,403);
            }
            abort_unless(in_array($record->status,[Status::Received,Status::InProgress,Status::Blocked,Status::Returned],true),409);
            if ($item->completed_at !== null) { return; }
            $item->forceFill(['completed_at'=>now(),'completed_by'=>$actor->id,'result_note'=>$note ?: null])->save();
            $record->events()->create(['actor_id'=>$actor->id,'event_type'=>'work_item_completed','note'=>$note ?: null,
                'occurred_at'=>now(),'metadata'=>['item_id'=>$item->id]]);
        });
    }

    public function upload(User $actor, ManagementDirective $directive, UploadedFile $file,?string $agentOperationId=null,?int $expectedEventId=null): ManagementDirectiveAttachment
    {
        abort_unless($agentOperationId===null|| (Str::isUuid($agentOperationId)&&$expectedEventId!==null),422);
        Validator::make(['attachment'=>$file],['attachment'=>['required','file','max:10240','mimes:pdf,jpg,jpeg,png,webp,docx,xlsx,txt']])->validate();
        $path=null;
        try {
            return DB::transaction(function () use ($actor,$directive,$file,$agentOperationId,$expectedEventId,&$path): ManagementDirectiveAttachment {
                $record=ManagementDirective::whereKey($directive->id)->lockForUpdate()->firstOrFail();
                abort_unless($this->access->canView($actor,$record) && ((int)$record->assigned_to === (int)$actor->id || $this->canManage($actor,$record)),403);
                abort_unless(! $record->status->isTerminal(),409);
                if($agentOperationId!==null) {
                    abort_unless((int)$record->assigned_to===(int)$actor->id && in_array($record->status,[Status::InProgress,Status::Returned],true),403);
                    $existing=$record->events()->where('actor_id',$actor->id)->where('event_type','attachment_uploaded')
                        ->where('metadata->agent_operation_id',$agentOperationId)->lockForUpdate()->first();
                    if($existing) return $record->attachments()->whereKey($existing->metadata['attachment_id'])->where('uploaded_by',$actor->id)->firstOrFail();
                    $last=(int)$record->events()->latest('id')->lockForUpdate()->value('id');
                    if($last!==$expectedEventId)throw ValidationException::withMessages(['question'=>'وضعیت دستور تغییر کرده است. پیش از ثبت مدرک، پیش‌نویس را دوباره بررسی کنید.']);
                }
                $filename=(string)Str::uuid().'.'.$file->extension();
                $path=Storage::disk('local')->putFileAs('management-secretariat/'.$record->public_id,$file,$filename);
                if (! $path) { throw new \RuntimeException('Attachment storage failed.'); }
                $safeName=mb_substr(preg_replace('/[^\pL\pN ._()\-]+/u','_',basename($file->getClientOriginalName())) ?: 'attachment',0,160);
                $attachment=ManagementDirectiveAttachment::forceCreate([
                    'directive_id'=>$record->id,'uploaded_by'=>$actor->id,'file_path'=>$path,'original_name'=>$safeName,
                    'size'=>$file->getSize(),'sha256'=>hash_file('sha256',Storage::disk('local')->path($path)),
                ]);
                $record->events()->create(['actor_id'=>$actor->id,'event_type'=>'attachment_uploaded','occurred_at'=>now(),'metadata'=>['attachment_id'=>$attachment->id]+($agentOperationId?['agent_operation_id'=>$agentOperationId]:[])]);
                return $attachment;
            });
        } catch (Throwable $e) {
            if ($path) { Storage::disk('local')->delete($path); }
            throw $e;
        }
    }

    public function download(User $actor,int $id)
    {
        $attachment=ManagementDirectiveAttachment::with('directive')->findOrFail($id);
        abort_unless($this->access->canView($actor,$attachment->directive),404);
        $disk=Storage::disk('local');
        abort_unless(str_starts_with($attachment->file_path,'management-secretariat/'.$attachment->directive->public_id.'/')
            && $disk->exists($attachment->file_path),404);
        abort_unless(hash_equals($attachment->sha256,hash_file('sha256',$disk->path($attachment->file_path))),409);
        return $disk->download($attachment->file_path,$attachment->original_name,[
            'Content-Type'=>'application/octet-stream','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store',
        ]);
    }
}
