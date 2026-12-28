<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\FormSubmissionStatus;
use App\Enums\ManagementDirectiveStatus as Status;
use App\Enums\SecretariatRole;
use App\Models\FormSubmission;
use App\Models\ManagementDirective;
use App\Models\SecretariatAgendaEntry;
use App\Models\SecretariatCommission;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CommissionAgenda
{
    public function __construct(private readonly DirectiveAccess $access) {}

    public function isSecretary(User $user, SecretariatCommission $commission): bool
    {
        return $this->access->membership($user, (int) $commission->company_id)?->role === SecretariatRole::CommissionSecretary
            && $commission->secretaries()->whereKey($user->id)->exists();
    }

    public function queue(User $actor, ManagementDirective $directive, SecretariatCommission $commission): SecretariatAgendaEntry
    {
        return DB::transaction(function () use ($actor, $directive, $commission): SecretariatAgendaEntry {
            $directive = ManagementDirective::whereKey($directive->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->canIssue($actor, (int) $directive->company_id)
                && (int) $directive->issued_by === (int) $actor->id, 403);
            $commission = SecretariatCommission::with('template')->findOrFail($commission->id);
            abort_unless($commission->is_active && $commission->template?->is_active
                && (int) $commission->company_id === (int) $directive->company_id, 422);
            abort_unless(in_array($directive->status, [Status::Draft, Status::AwaitingCommission], true), 409);
            $prior = SecretariatAgendaEntry::where('active_key', (string) $directive->id)->first();
            if ($prior) {
                abort_unless((int) $prior->commission_id === (int) $commission->id, 409);
                return $prior;
            }
            $entry = SecretariatAgendaEntry::forceCreate([
                'directive_id' => $directive->id, 'commission_id' => $commission->id,
                'active_key' => (string) $directive->id, 'state' => 'queued',
            ]);
            $directive->forceFill(['status' => Status::AwaitingCommission, 'issued_at' => $directive->issued_at ?? now()])->save();
            $directive->events()->create(['actor_id' => $actor->id, 'event_type' => 'commission_queued',
                'occurred_at' => now(), 'metadata' => ['commission_id' => $commission->id]]);
            return $entry;
        });
    }

    public function attachPending(User $actor, FormSubmission $submission): int
    {
        $commission = SecretariatCommission::where('form_template_id', $submission->form_template_id)->where('is_active', true)->first();
        if (! $commission || ! $this->isSecretary($actor, $commission)) { return 0; }
        abort_unless((int) $submission->submitted_by === (int) $actor->id && $submission->status === FormSubmissionStatus::Draft, 403);

        return DB::transaction(function () use ($submission, $commission): int {
            $saved = FormSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();
            abort_unless(! $this->isCancelledDraft($saved->id),409);
            abort_unless($saved->status === FormSubmissionStatus::Draft && (int) $saved->form_template_id === (int) $commission->form_template_id, 409);
            $entries = $commission->agenda()->where('state', 'queued')->whereNotNull('active_key')->with('directive')->lockForUpdate()->get();
            foreach ($entries as $entry) {
                $directive = $entry->directive;
                abort_unless((int) $directive->company_id === (int) $commission->company_id, 409);
                $entry->forceFill(['form_submission_id' => $saved->id, 'state' => 'attached', 'snapshot' => [
                    'public_id' => $directive->public_id, 'title' => $directive->title, 'description' => $directive->description,
                    'issuer_role' => $directive->issuer_role->value, 'priority' => $directive->priority,
                    'issued_at' => $directive->issued_at?->toIso8601String(), 'requested_due_at' => $directive->due_at?->toIso8601String(),
                    'confidential' => $directive->confidential,
                ]])->save();
            }
            return $entries->count();
        });
    }

    public function queuedEntries(User $actor, int $templateId): Collection
    {
        $commission = SecretariatCommission::where('form_template_id', $templateId)->where('is_active', true)->first();
        if (! $commission || ! $this->isSecretary($actor, $commission)) { return new Collection; }
        return $commission->agenda()->where('state', 'queued')->with(['directive', 'commission'])->get();
    }

    public function visibleEntries(User $actor, FormSubmission $submission): Collection
    {
        if (! $actor->is_active || ! $submission->isVisibleTo($actor)) { return new Collection; }
        $entries = SecretariatAgendaEntry::where('form_submission_id', $submission->id)->with(['directive', 'commission'])->get();
        return new Collection($entries->filter(fn ($entry) => $this->isSecretary($actor, $entry->commission)
            || $this->access->canView($actor, $entry->directive))->values()->all());
    }

    public function recordDecision(User $actor, SecretariatAgendaEntry $entry, array $input): void
    {
        $data = Validator::make($input, [
            'decision' => ['required', Rule::in(['approved_for_execution', 'deferred', 'rejected'])],
            'decision_note' => ['required', 'string', 'max:4000'],
            'proposed_assignee' => ['required_if:decision,approved_for_execution', 'nullable', 'integer'],
            'proposed_due_at' => ['required_if:decision,approved_for_execution', 'nullable', 'date', 'after:now'],
        ])->validate();

        DB::transaction(function () use ($actor, $entry, $data): void {
            $submission = FormSubmission::whereKey($entry->form_submission_id)->lockForUpdate()->firstOrFail();
            $entry = SecretariatAgendaEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $entry->form_submission_id === (int) $submission->id && (int) $entry->commission->form_template_id === (int) $submission->form_template_id, 409);
            abort_unless($this->isSecretary($actor, $entry->commission) && (int) $submission->submitted_by === (int) $actor->id, 403);
            abort_unless($entry->state === 'attached' && $submission->status === FormSubmissionStatus::Draft && ! $this->isCancelledDraft($submission->id), 409);
            if ($data['decision'] === 'approved_for_execution') {
                $assignee = User::whereKey($data['proposed_assignee'])->where('is_active', true)->first();
                if (! $assignee || (int) $assignee->id === (int) $entry->directive->issued_by || ! $this->access->membership($assignee, (int) $entry->commission->company_id)) {
                    throw ValidationException::withMessages(['proposed_assignee' => 'مسئول فعال و مجاز همین سازمان را انتخاب کنید.']);
                }
            }
            $snapshot = $entry->snapshot ?? [];
            $snapshot['proposed_assignee_name'] = $data['decision'] === 'approved_for_execution' ? $assignee->name : null;
            $entry->forceFill([
                'snapshot' => $snapshot,
                'decision' => $data['decision'], 'decision_note' => $data['decision_note'],
                'proposed_assignee' => $data['decision'] === 'approved_for_execution' ? $data['proposed_assignee'] : null,
                'proposed_due_at' => $data['decision'] === 'approved_for_execution' ? $data['proposed_due_at'] : null,
            ])->save();
        });
    }

    /** Called only after final form approval. Never creates duplicate generic Task or lets committee close the directive. */
    public function finalizeApproved(FormSubmission $submission): int
    {
        return DB::transaction(function () use ($submission): int {
            $submission = FormSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();
            if ($submission->status !== FormSubmissionStatus::Approved) { return 0; }
            $entries = SecretariatAgendaEntry::where('form_submission_id', $submission->id)->where('state', 'attached')->lockForUpdate()->get();
            foreach ($entries as $entry) {
                $directive = ManagementDirective::whereKey($entry->directive_id)->lockForUpdate()->firstOrFail();
                if ($directive->status !== Status::AwaitingCommission) {
                    $entry->forceFill(['state' => 'finalized', 'active_key' => null, 'finalized_at' => now()])->save();
                    continue;
                }
                $decision = $entry->decision ?? 'deferred';
                if (!$entry->decision) $entry->forceFill(['decision_note'=>'تصمیم ثبت نشده بود؛ دستور بدون خاتمه به صف جلسه بعد بازگشت.']);
                $assignee = $entry->proposed_assignee ? User::find($entry->proposed_assignee) : null;
                if ($decision === 'approved_for_execution' && (! $assignee || (int)$assignee->id===(int)$directive->issued_by || ! $this->access->membership($assignee, (int) $directive->company_id) || ! $entry->proposed_due_at?->isFuture())) {
                    $decision = 'deferred';
                    $entry->forceFill(['decision_note'=>trim(($entry->decision_note??'')."\nبازگشت خودکار به صف: مسئول یا موعد پیشنهادی در زمان تأیید نهایی دیگر معتبر نبود.")]);
                }
                $entry->forceFill(['state' => 'finalized', 'decision' => $decision, 'active_key' => null, 'finalized_at' => now()])->save();
                if ($decision === 'approved_for_execution') {
                    $directive->forceFill(['assigned_to' => $entry->proposed_assignee, 'due_at' => $entry->proposed_due_at, 'status' => Status::Issued])->save();
                } elseif ($decision === 'deferred') {
                    SecretariatAgendaEntry::forceCreate(['directive_id' => $directive->id, 'commission_id' => $entry->commission_id,
                        'state' => 'queued', 'active_key' => (string) $directive->id]);
                } else {
                    $directive->forceFill(['status' => Status::Blocked])->save();
                }
                $directive->events()->create(['event_type' => 'commission_decision', 'note' => $entry->decision_note,
                    'occurred_at' => now(), 'metadata' => ['decision' => $decision, 'form_submission_id' => $submission->id]]);
            }
            return $entries->count();
        });
    }

    public function isCancelledDraft(int $id): bool
    {
        return Schema::hasTable('secretariat_cancelled_drafts') && DB::table('secretariat_cancelled_drafts')->where('form_submission_id',$id)->exists();
    }

    public function assertReady(FormSubmission $draft): void
    {
        abort_unless(! $this->isCancelledDraft($draft->id),409);
        if (SecretariatAgendaEntry::where('form_submission_id',$draft->id)->where('state','attached')->whereNull('decision')->exists()) {
            throw ValidationException::withMessages(['data.form_template_id'=>'برای همه دستورهای متصل، تصمیم صریح ثبت کنید؛ در صورت نیاز «جلسه بعد» را انتخاب کنید.']);
        }
    }

    /** Cancel a private unsubmitted draft, keep its values and immutable agenda history, requeue active directives. */
    public function cancelDraft(User $actor,FormSubmission $submission): void
    {
        DB::transaction(function () use ($actor,$submission): void {
            $record=FormSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();
            abort_unless($record->isUnsubmittedDraft() && (int)$record->submitted_by===(int)$actor->id && $actor->is_active,403);
            if ($this->isCancelledDraft($record->id)) { return; }
            $entries=SecretariatAgendaEntry::where('form_submission_id',$record->id)->where('state','attached')->lockForUpdate()->get();
            foreach($entries as $entry) {
                abort_unless($this->isSecretary($actor,$entry->commission),403);
                $key=$entry->active_key;
                $entry->forceFill(['state'=>'cancelled_session','active_key'=>null,'finalized_at'=>now()])->save();
                if ($key!==null) {
                    SecretariatAgendaEntry::forceCreate(['directive_id'=>$entry->directive_id,'commission_id'=>$entry->commission_id,'state'=>'queued','active_key'=>$key]);
                }
            }
            DB::table('secretariat_cancelled_drafts')->insert(['form_submission_id'=>$record->id,'cancelled_by'=>$actor->id,'reason'=>'لغو پیش‌نویس کمیسیون با حفظ خصوصی سابقه','cancelled_at'=>now()]);
        });
    }

    /** Recovery after an interrupted observer; replays only unfinalized entries from actual final form statuses. */
    public function reconcile(): int
    {
        if (! Schema::hasTable('secretariat_agenda_entries')) { return 0; }
        $count=0;
        FormSubmission::whereIn('id',SecretariatAgendaEntry::where('state','attached')->whereNotNull('form_submission_id')->select('form_submission_id'))
            ->whereIn('status',[FormSubmissionStatus::Approved->value,FormSubmissionStatus::Rejected->value,FormSubmissionStatus::Cancelled->value])
            ->chunkById(50,function($submissions) use (&$count): void {
                foreach($submissions as $submission) {
                    if ($submission->status===FormSubmissionStatus::Approved) { $count+=$this->finalizeApproved($submission); }
                    else { $this->requeueCancelled($submission); }
                }
            });
        return $count;
    }

    public function requeueCancelled(FormSubmission $submission): void
    {
        if (! in_array($submission->fresh()->status, [FormSubmissionStatus::Rejected, FormSubmissionStatus::Cancelled], true)) { return; }
        DB::transaction(function () use ($submission): void {
            foreach (SecretariatAgendaEntry::where('form_submission_id', $submission->id)->where('state', 'attached')->lockForUpdate()->get() as $entry) {
                $key = $entry->active_key;
                $entry->forceFill(['state' => 'cancelled_session', 'active_key' => null, 'finalized_at' => now()])->save();
                if ($key !== null) {
                    SecretariatAgendaEntry::forceCreate(['directive_id' => $entry->directive_id, 'commission_id' => $entry->commission_id, 'state' => 'queued', 'active_key' => $key]);
                }
            }
        });
    }
}
