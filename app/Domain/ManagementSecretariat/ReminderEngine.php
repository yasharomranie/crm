<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\ManagementDirectiveStatus as Status;
use App\Models\ManagementDirective;
use App\Models\SecretariatNotificationOutbox as Outbox;
use App\Models\SecretariatNotificationSetting as Setting;
use App\Models\User;
use App\Notifications\SecretariatDirectiveReminder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class ReminderEngine
{
    public function __construct(private readonly DirectiveAccess $access) {}

    /** One run of the scheduler: no AI involved. */
    public function scan(?Carbon $now=null): int
    {
        if (! Schema::hasTable('secretariat_notification_settings') || ! Schema::hasTable('secretariat_notification_outbox')) { return 0; }
        $now=($now ?? now())->copy()->timezone('Asia/Tehran');
        $count=0;
        foreach (Setting::where('is_enabled',true)->get() as $setting) {
            $created=0; $errors=0;
            $allowed=$this->withinWindow($setting,$now);
            if ($allowed) {
                ManagementDirective::where('company_id',$setting->company_id)
                    ->whereNotIn('status',[Status::Draft->value,Status::Closed->value,Status::Cancelled->value])
                    ->chunkById(100,function($records) use ($setting,$now,&$created,&$errors): void {
                        foreach($records as $record) {
                            try {
                                $created+=DB::transaction(function () use ($record,$setting,$now): int {
                                    $current=ManagementDirective::whereKey($record->id)->lockForUpdate()->first();
                                    if (!$current) { return 0; }
                                    $n=0;
                                    $candidates=$this->candidates($current,$setting,$now);
                                    // A pending reminder that no longer matches the current workflow
                                    // must not suppress a new actionable reminder. Never replace a
                                    // claimed or attempted delivery: the daily cap still applies.
                                    $currentKeys=[];
                                    foreach ($candidates as [$recipientId,$kind,$window]) {
                                        $currentKeys[(int)$recipientId.'|'.$kind.'|'.$window]=true;
                                    }
                                    Outbox::where('directive_id',$current->id)->where('state','pending')
                                        ->whereIn('kind',FollowupPolicy::RECURRING)->chunkById(100,function($rows) use ($currentKeys,$now): void {
                                            foreach ($rows as $row) {
                                                $key=(int)$row->recipient_id.'|'.$row->kind.'|'.$row->window_key;
                                                if (!isset($currentKeys[$key])) {
                                                    Outbox::whereKey($row->id)->where('state','pending')->update([
                                                        'state'=>'skipped','result_code'=>'stale','resolved_at'=>$now,
                                                    ]);
                                                }
                                            }
                                        });
                                    foreach ($candidates as [$recipientId,$kind,$window]) {
                                        $recipient=User::find($recipientId);
                                        if (!$recipient || !$recipient->can('management-secretariat-dashboard.access') || !$this->access->canView($recipient,$current)) { continue; }
                                        foreach ($this->channels($setting,$recipient) as $channel) {
                                            if (in_array($kind,FollowupPolicy::RECURRING,true) && $this->hasDailyFollowup($current,(int)$recipientId,$channel,$kind,$now)) { continue; }
                                            $fingerprint=hash('sha256',implode('|',[$current->id,$recipientId,$channel,$kind,$window]));
                                            $outbox=Outbox::unguarded(fn()=>Outbox::firstOrCreate(['fingerprint'=>$fingerprint],[
                                                'directive_id'=>$current->id,'recipient_id'=>$recipientId,'channel'=>$channel,'kind'=>$kind,'window_key'=>$window,'state'=>'pending',
                                            ]));
                                            $n+=(int)$outbox->wasRecentlyCreated;
                                        }
                                    }
                                    return $n;
                                },3);
                            } catch (Throwable $e) { $errors++; report($e); }
                        }
                    });
            }
            $count+=$created;
            // A successful scan with zero results is still evidence that the scheduler ran.
            try { Cache::put('secretariat.followup.scan.'.(int)$setting->company_id,[
                'at'=>$now->toIso8601String(),'within_window'=>$allowed,'queued'=>$created,'errors'=>$errors,
            ],now()->addDays(3)); } catch (Throwable $e) { report($e); }
        }
        return $count;
    }

    private function channels(Setting $setting, User $user): array
    {
        return array_values(array_filter([$setting->database_enabled?'database':null,$setting->push_enabled && $user->pushSubscriptions()->exists()?'webpush':null,app(SecretariatSms::class)->eligible($setting,$user)?'sms':null]));
    }

    public function withinWindow(Setting $setting,Carbon $now): bool
    {
        $allowed=$setting->working_days ?? [0,1,2,3,4,6];
        if (! in_array($now->dayOfWeek,$allowed,true)) { return false; }
        $time=$now->format('H:i');
        $from=$setting->quiet_ends_at; $to=$setting->quiet_starts_at;
        return $from < $to ? $time >= $from && $time < $to : ($from > $to && ($time >= $from || $time < $to));
    }

    private function hasDailyFollowup(ManagementDirective $record,int $recipient,string $channel,string $kind,Carbon $now): bool
    {
        $base=Outbox::where('directive_id',$record->id)->where('recipient_id',$recipient)->where('channel',$channel);
        $start=$now->copy()->startOfDay()->timezone(config('app.timezone','Asia/Tehran'));
        // One recurring follow-up per day; initial assignment and review are separate lifecycle notifications.
        $already=(clone $base)->whereIn('kind',array_merge(FollowupPolicy::RECURRING,['manual_followup']))
            ->whereIn('state',['pending','sending','accepted','attempted','uncertain'])
            ->where(fn($q)=>$q->whereIn('state',['pending','sending'])->orWhere('resolved_at','>=',$start)->orWhere('created_at','>=',$start))->exists();
        if ($already) { return true; }
        // Avoid delivering assignment and deadline reminder together. Receipt follow-up has its own elapsed-time clock.
        $initial=(clone $base)->where('kind','assigned');
        if ((clone $initial)->whereIn('state',['pending','sending'])->exists()) { return true; }
        return $kind!=='receipt_followup' && $record->status===Status::Issued &&
            $initial->whereIn('state',['accepted','attempted','uncertain'])->where('resolved_at','>=',$start)->exists();
    }

    public function lifecycleEvent(ManagementDirective $record)
    {
        return $record->events()->whereIn('event_type',['issued','reassigned','commission_decision','reopened','returned_for_correction'])->latest('id')->first();
    }

    public function lastResponse(ManagementDirective $record,$lifecycle=null)
    {
        if (!$record->assigned_to) { return null; }
        return $record->events()->where('actor_id',$record->assigned_to)
            ->whereIn('event_type',['received','started','progress_reported','blocker_reported','submitted_for_review','extension_requested'])
            ->when($lifecycle,fn($q)=>$q->where('id','>',$lifecycle->id))->latest('id')->first();
    }

    private function validManager(ManagementDirective $record,?int $id): bool
    {
        if (!$id || $id===(int)$record->assigned_to) { return false; }
        $user=User::find($id);
        return (bool)($user && $this->access->canIssue($user,(int)$record->company_id)
            && $user->can('management-secretariat-dashboard.access') && $this->access->canView($user,$record));
    }

    private function escalationRecipients(ManagementDirective $record): array
    {
        $issuer=(int)$record->issued_by; $supervisor=(int)$record->supervisor_id;
        $first=$this->validManager($record,$supervisor)?$supervisor:($this->validManager($record,$issuer)?$issuer:null);
        $ids=$first?[$first]:[];
        if (in_array($record->priority,['urgent','critical'],true) && $this->validManager($record,$issuer)) { $ids[]=$issuer; }
        return array_values(array_unique($ids));
    }

    /** Current candidate computation is read-only and always subject to send-time permission rechecks. */
    public function candidates(ManagementDirective $record,Setting $setting,Carbon $now): array
    {
        if ($record->status === Status::Draft || $record->status->isTerminal()) { return []; }
        $date='date:'.$now->toDateString();
        $result=[];
        $managerIds=$this->escalationRecipients($record);
        $escalate=function(string $kind) use (&$result,$managerIds,$date): void {
            foreach($managerIds as $id){ $result[]=[$id,$kind,$date]; }
        };
        if ($record->status === Status::AwaitingReview) {
            // Only the issuer may close the directive; do not nag an employee or an unauthorized supervisor.
            if ($issuer=User::find($record->issued_by)) { if ($issuer->can('management-secretariat-dashboard.access') && $this->access->canClose($issuer,$record)) { $result[]=[$record->issued_by,'review',$date]; } }
            return $result;
        }
        if ($record->status === Status::AwaitingCommission) {
            if ($record->due_at && $record->due_at->lte($now)) { $escalate('escalation'); }
            return FollowupPolicy::consolidate($result);
        }
        if (!$record->assigned_to) {
            $escalate('missing_assignee');
            return FollowupPolicy::consolidate($result);
        }
        $assignee=User::find($record->assigned_to);
        if (!$assignee || !$this->access->membership($assignee,(int)$record->company_id) || !$assignee->can('management-secretariat-dashboard.access')) {
            $escalate('inactive_assignee');
            return FollowupPolicy::consolidate($result);
        }

        $lifecycle=$this->lifecycleEvent($record);
        $response=$this->lastResponse($record,$lifecycle);
        $anchor=$response?->occurred_at ?? $lifecycle?->occurred_at ?? $record->issued_at;
        $stage=FollowupPolicy::stage($anchor,$now,(int)$setting->escalation_hours);
        $extension=$record->events()->whereIn('event_type',['extension_requested','due_changed','reassigned','reopened','returned_for_correction','submitted_for_review'])
            ->when($lifecycle,fn($q)=>$q->where('id','>=',$lifecycle->id))->latest('id')->first();
        if ($extension?->event_type==='extension_requested' && $this->validManager($record,(int)$record->issued_by) && ($this->access->membership(User::find($record->issued_by),(int)$record->company_id)?->role===$record->issuer_role)) {
            $result[]=[$record->issued_by,'extension_review',$date];
        }
        if ($record->status === Status::Blocked) {
            // The employee already reported a blocker. Ask management for a decision, not duplicate progress.
            $escalate('blocked_review');
            return FollowupPolicy::consolidate($result);
        }
        if ($record->status === Status::Issued) {
            $key='event:'.($lifecycle?->id ?? 'original');
            $result[]=[$record->assigned_to,'assigned',$key];
            $firstAttempt=Outbox::where('directive_id',$record->id)->where('recipient_id',$record->assigned_to)
                ->where('kind','assigned')->where('window_key',$key)->whereIn('state',['accepted','attempted','uncertain'])
                ->whereNotNull('resolved_at')->oldest('resolved_at')->first();
            $receiptAnchor=$firstAttempt?->resolved_at && (!$anchor || $firstAttempt->resolved_at->gt($anchor))?$firstAttempt->resolved_at:$anchor;
            $receiptStage=FollowupPolicy::stage($receiptAnchor,$now,(int)$setting->escalation_hours);
            if (in_array($receiptStage,['followup','escalate'],true)) { $result[]=[$record->assigned_to,'receipt_followup',$date]; }
            if ($stage==='escalate') { $escalate('unreceived'); }
        } elseif (in_array($record->status,[Status::Received,Status::InProgress,Status::Returned],true)) {
            if (in_array($stage,['followup','escalate'],true)) { $result[]=[$record->assigned_to,'stale_report',$date]; }
            if ($stage==='escalate') { $escalate('stale_report_escalation'); }
        }
        if ($record->due_at) {
            $due=$record->due_at->copy()->timezone('Asia/Tehran');
            if ($due->lte($now)) {
                $result[]=[$record->assigned_to,'overdue',$date];
                if ($due->lte($now->copy()->subHours(max(1,(int)$setting->escalation_hours)))) { $escalate('escalation'); }
            } elseif ($due->isSameDay($now)) { $result[]=[$record->assigned_to,'due_today',$date]; }
            elseif ($due->isSameDay($now->copy()->addDay())) { $result[]=[$record->assigned_to,'due_tomorrow',$date]; }
        } else { $escalate('missing_deadline'); }
        return FollowupPolicy::consolidate($result);
    }

    /** At most one attempt for network delivery; uncertainty is visible, never silently resent. */
    public function dispatch(?Carbon $now=null,int $limit=100): int
    {
        if (! Schema::hasTable('secretariat_notification_outbox')) { return 0; }
        $now=($now ?? now())->copy()->timezone('Asia/Tehran');
        Outbox::where('state','sending')->where('claimed_at','<',$now->copy()->subMinutes(20))->update([
            'state'=>'uncertain','result_code'=>'interrupted_attempt','resolved_at'=>$now,
        ]);
        $enabled=Setting::where('is_enabled',true)->get();
        $enabledIds=$enabled->pluck('company_id')->all();
        Outbox::where('state','pending')->whereHas('directive',fn($q)=>$q->whereNotIn('company_id',$enabledIds))
            ->update(['state'=>'skipped','result_code'=>'disabled','resolved_at'=>$now]);
        $eligible=$enabled->filter(fn($s)=>$this->withinWindow($s,$now))->pluck('company_id')->all();
        if (! $eligible) { return 0; }
        $sent=0;
        foreach(Outbox::where('state','pending')->whereHas('directive',fn($q)=>$q->whereIn('company_id',$eligible))
            ->oldest('id')->limit(min(500,max(1,$limit)))->pluck('id') as $id) {
            $directiveId=Outbox::whereKey($id)->value('directive_id');
            if (!$directiveId) { continue; }
            try { $claimed=DB::transaction(function () use ($id,$now,$directiveId): ?Outbox {
                $directive=ManagementDirective::whereKey($directiveId)->lockForUpdate()->first();
                if (!$directive) { return null; }
                $row=Outbox::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($row->state !== 'pending') { return null; }
                $recipient=$row->recipient;
                $setting=Setting::where('company_id',$directive->company_id)->first();
                if (! $setting?->is_enabled || ! $recipient?->is_active || ! $recipient->can('management-secretariat-dashboard.access')
                    || ! $this->access->canView($recipient,$directive) || ! in_array($row->channel,$this->channels($setting,$recipient),true)) {
                    $row->forceFill(['state'=>'skipped','result_code'=>'revoked_or_disabled','resolved_at'=>$now])->save(); return null;
                }
                if (! $this->withinWindow($setting,$now)) { return null; }
                if (in_array($row->kind,FollowupPolicy::RECURRING,true)) {
                    $start=$now->copy()->startOfDay()->timezone(config('app.timezone','Asia/Tehran'));
                    $sameDay=Outbox::where('directive_id',$directive->id)->where('recipient_id',$row->recipient_id)->where('channel',$row->channel)
                        ->where('id','!=',$row->id)->whereIn('kind',array_merge(FollowupPolicy::RECURRING,['manual_followup']))
                        ->whereIn('state',['sending','accepted','attempted','uncertain'])
                        ->where(fn($q)=>$q->where('state','sending')->orWhere('resolved_at','>=',$start)->orWhere('created_at','>=',$start))->exists();
                    if ($sameDay) { $row->forceFill(['state'=>'skipped','result_code'=>'daily_followup_dedup','resolved_at'=>$now])->save(); return null; }
                }
                $stillValid=collect($this->candidates($directive,$setting,$now))->contains(fn($candidate)=>(int)$candidate[0]===(int)$row->recipient_id && $candidate[1]===$row->kind && $candidate[2]===$row->window_key);
                if (! $stillValid) {
                    $row->forceFill(['state'=>'skipped','result_code'=>'stale','resolved_at'=>$now])->save(); return null;
                }

                if ($row->channel==='database') {
                    // Local database notification and delivery record commit atomically.
                    Notification::sendNow($recipient,new SecretariatDirectiveReminder($row->kind,$directive->public_id,'database'));
                    $row->forceFill(['state'=>'accepted','result_code'=>'database_written','resolved_at'=>$now])->save();
                    return $row;
                }

                if ($row->channel==='sms' && ! app(SecretariatSms::class)->claimAllowed($setting,$recipient,$now)) {
                    $row->forceFill(['state'=>'skipped','result_code'=>'sms_cap_or_revoked','resolved_at'=>$now])->save(); return null;
                }
                $row->forceFill(['state'=>'sending','claimed_at'=>$now])->save();
                return $row;
            },3); } catch (Throwable $e) { report($e); continue; }
            if (! $claimed) { continue; }
            if ($claimed->state==='accepted') { $sent++; continue; }
            // Recheck workflow state just before network delivery, after releasing the claim lock.
            $freshDirective=$claimed->directive()->first();
            $freshRecipient=$claimed->recipient()->first();
            $freshSetting=$freshDirective?Setting::where('company_id',$freshDirective->company_id)->first():null;
            $stillValid=$freshDirective && $freshRecipient && $freshSetting?->is_enabled
                && $freshRecipient->is_active && $freshRecipient->can('management-secretariat-dashboard.access')
                && $this->access->canView($freshRecipient,$freshDirective)
                && $this->withinWindow($freshSetting,$now)
                && in_array($claimed->channel,$this->channels($freshSetting,$freshRecipient),true)
                && collect($this->candidates($freshDirective,$freshSetting,$now))->contains(fn($candidate)=>(int)$candidate[0]===(int)$claimed->recipient_id && $candidate[1]===$claimed->kind && $candidate[2]===$claimed->window_key);
            if (!$stillValid) {
                $claimed->forceFill(['state'=>'skipped','result_code'=>'stale_after_claim','resolved_at'=>$now])->save(); continue;
            }
            if ($claimed->channel==='sms') {
                try { $state=app(SecretariatSms::class)->send($claimed); } catch (Throwable $e) { report($e); $state='uncertain'; }
                $claimed->forceFill(['state'=>$state,'result_code'=>'sms_'.$state,'resolved_at'=>$now])->save();
                $sent+=(int)($state==='accepted'); continue;
            }
            try {
                Notification::sendNow($claimed->recipient,new SecretariatDirectiveReminder($claimed->kind,$claimed->directive->public_id,'webpush'));
                $claimed->forceFill(['state'=>'attempted','result_code'=>'push_attempted','resolved_at'=>$now])->save();
                $sent++;
            } catch (Throwable) {
                $claimed->forceFill(['state'=>'uncertain','result_code'=>'push_exception','resolved_at'=>$now])->save();
            }
        }
        return $sent;
    }
}
