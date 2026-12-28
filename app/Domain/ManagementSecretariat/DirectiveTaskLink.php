<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\ManagementDirective;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Existing manual execution task only. No private directive content is ever copied to the generic task system. */
final class DirectiveTaskLink
{
    public function __construct(private readonly DirectiveAccess $access) {}

    private function manage(User $actor,ManagementDirective $directive): bool
    {
        return ! $directive->confidential && ! $directive->status->isTerminal() && $directive->assigned_to
            && $this->access->canView($actor,$directive) && $this->access->canIssue($actor,(int)$directive->company_id)
            && in_array((int)$actor->id,[(int)$directive->issued_by,(int)$directive->supervisor_id],true);
    }
    private function eligible(ManagementDirective $directive): Builder
    {
        return Task::where('task_type',TaskType::Manual->value)->whereNull('source_type')->whereNull('source_id')
            ->where('assigned_to',$directive->assigned_to)
            ->whereIn('assigned_by',array_filter([$directive->issued_by,$directive->supervisor_id]))
            ->whereHas('department',fn($q)=>$q->where('company_id',$directive->company_id));
    }
    public function choices(User $actor,ManagementDirective $directive): array
    {
        if (! $this->manage($actor,$directive)) { return []; }
        return $this->eligible($directive)->where('status','!=',TaskStatus::Cancelled->value)
            ->whereNotIn('id',ManagementDirective::whereNotNull('task_id')->where('id','!=',$directive->id)->select('task_id'))
            ->latest('id')->limit(100)->get()->filter(fn(Task $task)=>$actor->can('view',$task))
            ->pluck('title','id')->all();
    }
    public function link(User $actor,ManagementDirective $directive,?int $id,string $reason): void
    {
        if (trim($reason)==='' || mb_strlen($reason)>4000) { throw ValidationException::withMessages(['note'=>'دلیل اتصال یا لغو اتصال را وارد کنید.']); }
        DB::transaction(function () use ($actor,$directive,$id,$reason): void {
            $record=ManagementDirective::whereKey($directive->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->manage($actor,$record),403);
            if ($id!==null) {
                $task=$this->eligible($record)->whereKey($id)->lockForUpdate()->firstOrFail();
                abort_unless($actor->can('view',$task) && $task->status!==TaskStatus::Cancelled,403);
                if (ManagementDirective::where('task_id',$id)->where('id','!=',$record->id)->exists()) {
                    throw ValidationException::withMessages(['linkedTask'=>'این تسک قبلاً به دستور دیگری متصل است.']);
                }
            }
            $before=$record->task_id;
            if ((int)$before===(int)$id) { return; }
            $record->forceFill(['task_id'=>$id])->save();
            $record->events()->create(['actor_id'=>$actor->id,'event_type'=>$id?'task_linked':'task_unlinked','note'=>$reason,
                'occurred_at'=>now(),'metadata'=>['previous_task_id'=>$before,'task_id'=>$id]]);
        });
    }
    public function visibleTask(User $actor,ManagementDirective $directive): ?Task
    {
        if ($directive->confidential || ! $directive->task_id || ! $this->access->canView($actor,$directive)) { return null; }
        $task=$this->eligible($directive)->whereKey($directive->task_id)->first();
        return $task && $actor->can('view',$task)?$task:null;
    }

    /** Existing task completion is execution evidence, never automatic managerial approval. */
    public function requireCompletion(ManagementDirective $directive): void
    {
        if (! $directive->task_id) { return; }
        $task=$this->eligible($directive)->whereKey($directive->task_id)->lockForUpdate()->first();
        if (! $task || $task->status!==TaskStatus::Done) {
            throw ValidationException::withMessages(['note'=>'تسک اجرایی متصل باید در بخش وظایف تکمیل شود. اگر ارجاع تغییر کرده، مدیر اتصال را بازبینی کند.']);
        }
    }
}
