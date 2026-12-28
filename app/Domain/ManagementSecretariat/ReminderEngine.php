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
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class ReminderEngine
{
    public function __construct(private readonly DirectiveAccess $access) {}

    /** One run of the scheduler: no AI involved. */
    public function scan(?Carbon $now=null): int
    {
        if (! Schema::hasTable('secretariat_notification_settings')) { return 0; }
        $now=($now ?? now())->copy()->timezone('Asia/Tehran');
        $count=0;
        foreach (Setting::where('is_enabled',true)->get() as $setting) {
            if (! $this->withinWindow($setting,$now)) { continue; }
            ManagementDirective::where('company_id',$setting->company_id)
                ->whereNotIn('status',[Status::Draft->value,Status::Closed->value,Status::Cancelled->value])
                ->chunkById(100,function($records) use ($setting,$now,&$count): void {
                    foreach($records as $record) {
                        foreach ($this->candidates($record,$setting,$now) as [$recipientId,$kind,$window]) {
                            $recipient=User::find($recipientId);
                            if (! $recipient || ! $recipient->can('management-secretariat-dashboard.access') || ! $this->access->canView($recipient,$record)) { continue; }
                            foreach($this->channels($setting,$recipient) as $channel) {
                                $fingerprint=hash('sha256',implode('|',[$record->id,$recipientId,$channel,$kind,$window]));
                                $outbox=Outbox::unguarded(fn () => Outbox::firstOrCreate(['fingerprint'=>$fingerprint],[
                                    'directive_id'=>$record->id,'recipient_id'=>$recipientId,'channel'=>$channel,'kind'=>$kind,'window_key'=>$window,'state'=>'pending',
                                ]));
                                $count+=(int)$outbox->wasRecentlyCreated;
                            }
                        }
                    }
                });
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

    private function candidates(ManagementDirective $record,Setting $setting,Carbon $now): array
    {
        if ($record->status === Status::Draft || $record->status->isTerminal()) { return []; }
        $date='date:'.$now->toDateString();
        $result=[];
        if ($record->status === Status::AwaitingReview) {
            $result[]=[$record->issued_by,'review',$date];
            if ($record->supervisor_id && $record->supervisor_id !== $record->issued_by) { $result[]=[$record->supervisor_id,'review',$date]; }
            return $result;
        }
        if ($record->status === Status::AwaitingCommission) {
            // Escalate to the issuer after the explicit requested deadline, even
            // while no execution assignee has been selected.
            if ($record->due_at && $record->due_at->lte($now)) { $result[]=[$record->issued_by,'escalation',$date]; }
            return $result;
        }
        if (! $record->assigned_to) {
            return [[$record->issued_by,'missing_assignee',$date]];
        }
        $assignee=User::find($record->assigned_to);
        if (! $assignee || ! $this->access->membership($assignee,(int)$record->company_id)) {
            $result[]=[$record->issued_by,'inactive_assignee',$date];
            if ($record->supervisor_id && $record->supervisor_id!==$record->issued_by) { $result[]=[$record->supervisor_id,'inactive_assignee',$date]; }
            return $result;
        }
        if ($record->assigned_to) {
            if (in_array($record->status,[Status::Received,Status::InProgress,Status::Blocked,Status::Returned],true)) {
                $last=$record->events()->whereIn('event_type',['received','started','progress_reported','blocker_reported','returned_for_correction'])->latest('id')->first();
                if (($last?->occurred_at ?? $record->issued_at)?->lte($now->copy()->subHours($setting->escalation_hours))) {
                    $result[]=[$record->assigned_to,'stale_report',$date];
                    if ($record->supervisor_id && $record->supervisor_id!==$record->assigned_to) { $result[]=[$record->supervisor_id,'stale_report',$date]; }
                    else { $result[]=[$record->issued_by,'stale_report',$date]; }
                }
            }
            if ($record->status === Status::Issued) {
                $latest=$record->events()->whereIn('event_type',['issued','reassigned','commission_decision','reopened'])->latest('id')->first();
                $key='event:'.($latest?->id ?? 'original');
                $result[]=[$record->assigned_to,'assigned',$key];
                if (($latest?->occurred_at ?? $record->issued_at)?->lte($now->copy()->subHours($setting->escalation_hours))) {
                    $result[]=[$record->supervisor_id ?? $record->issued_by,'unreceived',$date];
                }
            }
            if ($record->due_at) {
                $due=$record->due_at->copy()->timezone('Asia/Tehran');
                if ($due->lte($now)) {
                    $result[]=[$record->assigned_to,'overdue',$date];
                    if ($due->lte($now->copy()->subHours($setting->escalation_hours))) {
                        $result[]=[$record->supervisor_id ?? $record->issued_by,'escalation',$date];
                        if (in_array($record->priority,['urgent','critical'],true)) { $result[]=[$record->issued_by,'escalation',$date]; }
                    }
                } elseif ($due->isSameDay($now)) {
                    $result[]=[$record->assigned_to,'due_today',$date];
                } elseif ($due->isSameDay($now->copy()->addDay())) {
                    $result[]=[$record->assigned_to,'due_tomorrow',$date];
                }
            }
        }
        return $result;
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
            $claimed=DB::transaction(function () use ($id,$now): ?Outbox {
                $row=Outbox::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($row->state !== 'pending') { return null; }
                $directive=$row->directive; $recipient=$row->recipient;
                $setting=Setting::where('company_id',$directive->company_id)->first();
                if (! $setting?->is_enabled || ! $recipient?->is_active || ! $recipient->can('management-secretariat-dashboard.access')
                    || ! $this->access->canView($recipient,$directive) || ! in_array($row->channel,$this->channels($setting,$recipient),true)) {
                    $row->forceFill(['state'=>'skipped','result_code'=>'revoked_or_disabled','resolved_at'=>$now])->save(); return null;
                }
                if (! $this->withinWindow($setting,$now)) { return null; }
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
            });
            if (! $claimed) { continue; }
            if ($claimed->state==='accepted') { $sent++; continue; }
            if ($claimed->channel==='sms') {
                $state=app(SecretariatSms::class)->send($claimed);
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
