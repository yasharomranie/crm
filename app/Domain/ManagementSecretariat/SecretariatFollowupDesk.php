<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\User;
use App\Models\SecretariatNotificationOutbox as Outbox;
use App\Models\SecretariatNotificationSetting as Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** Read-only operational evidence. Existing outbox and directive history stay the source of truth. */
final class SecretariatFollowupDesk
{
    public function __construct(private readonly DirectiveAccess $access,private readonly DirectiveReportQuery $report,private readonly ReminderEngine $engine) {}

    public function dailyCounts(User $user,int $company,array $filters=[],?Carbon $now=null): array
    {
        $member=$this->access->membership($user,$company);
        abort_unless($member,403);
        $empty=['agent_queued'=>0,'agent_accepted'=>0,'agent_attempted'=>0,'agent_uncertain'=>0,'agent_pending'=>0,'agent_skipped'=>0,'agent_failed'=>0];
        if (!Schema::hasTable('secretariat_notification_outbox')) { return $empty; }
        $now=($now??now())->copy()->timezone('Asia/Tehran');
        $start=$now->copy()->startOfDay()->timezone(config('app.timezone','Asia/Tehran'));
        $end=$now->copy()->endOfDay()->timezone(config('app.timezone','Asia/Tehran'));
        $scope=$this->report->base($user,array_replace($filters,['company'=>$company]))->select('id');
        $base=Outbox::whereIn('directive_id',$scope)->whereBetween('created_at',[$start,$end])
            ->where('kind','!=','manual_followup');
        // Executors see their own recipient activity, not alerts sent to management.
        if (!$member->role->canIssue()) { $base->where('recipient_id',$user->id); }
        $states=(clone $base)->selectRaw('state,COUNT(*) AS total')->groupBy('state')->pluck('total','state');
        return [
            'agent_queued'=>(int)$states->sum(),
            'agent_accepted'=>(int)($states['accepted']??0),
            'agent_attempted'=>(int)($states['attempted']??0),
            'agent_uncertain'=>(int)($states['uncertain']??0),
            'agent_pending'=>(int)($states['pending']??0)+(int)($states['sending']??0),
            'agent_skipped'=>(int)($states['skipped']??0),
            'agent_failed'=>(int)$states->except(['accepted','attempted','uncertain','pending','sending','skipped'])->sum(),
        ];
    }

    public function snapshot(User $user,int $company,?Carbon $now=null): array
    {
        $member=$this->access->membership($user,$company);
        abort_unless($member,403);
        $now=($now??now())->copy()->timezone('Asia/Tehran');
        $counts=$this->dailyCounts($user,$company,[],$now);
        $setting=Schema::hasTable('secretariat_notification_settings') && Schema::hasTable('secretariat_notification_outbox')?Setting::where('company_id',$company)->first():null;
        $heartbeat=null;
        if ($member->role->canIssue()) {
            try {
                $heartbeat=Cache::get('secretariat.followup.scan.'.$company);
                if (is_array($heartbeat) && isset($heartbeat['at'])) {
                    $heartbeat['stale']=Carbon::parse($heartbeat['at'])->lt($now->copy()->subMinutes(15));
                } else { $heartbeat=null; }
            } catch (\Throwable) { $heartbeat=null; }
        }
        $open=$this->report->open($this->report->base($user,['company'=>$company]));
        $total=(clone $open)->count();
        $records=$open->with(['assignee','issuer'])->orderByRaw("CASE WHEN status='blocked' THEN 0 WHEN due_at IS NOT NULL AND due_at < ? THEN 1 WHEN status='awaiting_review' THEN 2 ELSE 3 END",[$now->copy()->timezone(config('app.timezone','Asia/Tehran'))])
            ->orderByRaw("CASE priority WHEN 'critical' THEN 0 WHEN 'urgent' THEN 1 ELSE 2 END")
            ->orderByRaw('CASE WHEN due_at IS NULL THEN 1 ELSE 0 END')->orderBy('due_at')->orderBy('id')->limit(15)->get();
        $cases=[];
        foreach($records as $record) {
            $lifecycle=$this->engine->lifecycleEvent($record);
            $response=$this->engine->lastResponse($record,$lifecycle);
            $last=Schema::hasTable('secretariat_notification_outbox')?Outbox::where('directive_id',$record->id)
                ->where('kind','!=','manual_followup')
                ->when(!$member->role->canIssue(),fn($q)=>$q->where('recipient_id',$user->id))->latest('id')->first():null;
            $anchor=$response?->occurred_at??$lifecycle?->occurred_at??$record->issued_at;
            $hours=max(1,(int)($setting?->escalation_hours??24));
            $planned=$setting?->is_enabled?$this->engine->candidates($record,$setting,$now):[];
            // Keep only currently authorized recipient evidence; candidate calculations are not actual sends.
            if (!$member->role->canIssue()) { $planned=array_filter($planned,fn($c)=>(int)$c[0]===(int)$user->id); }
            $labels=array_values(array_unique(array_map(fn($c)=>FollowupPolicy::label($c[1]),$planned)));
            $cases[]=[
                'title'=>$record->title,'public_id'=>$record->public_id,'assignee'=>$record->assignee?->name??'بدون مسئول',
                'status'=>$record->status->label(),'due'=>$record->due_at,
                'response_at'=>$response?->occurred_at,'response_kind'=>$response?->event_type,
                'last_kind'=>$last?->kind,'last_state'=>$last?->state,'last_at'=>$last?->resolved_at??$last?->created_at,
                'stage'=>FollowupPolicy::stage($anchor,$now,$hours),'planned'=>$labels,
                'actions'=>app(SecretariatWorkAgent::class)->actionsFor($user,$company,$record),
            ];
        }
        return ['counts'=>$counts,'cases'=>$cases,'open_total'=>$total,'heartbeat'=>$heartbeat,'policy_enabled'=>(bool)$setting?->is_enabled,
            'within_window'=>$setting?$this->engine->withinWindow($setting,$now):false,
            'followup_hours'=>max(1,(int)ceil(max(1,(int)($setting?->escalation_hours??24))/2)),
            'escalation_hours'=>max(1,(int)($setting?->escalation_hours??24))];
    }
}
