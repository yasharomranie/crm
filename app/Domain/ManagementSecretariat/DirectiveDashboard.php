<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\ManagementDirectiveStatus as Status;
use App\Models\SecretariatAgendaEntry;
use App\Models\User;
use App\Models\ManagementDirectiveEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class DirectiveDashboard
{
    public function __construct(private readonly DirectiveAccess $access,private readonly DirectiveReportQuery $report) {}

    public function snapshot(User $user, ?int $company = null, array $filters=[],int $page=1): array
    {
        if ($company !== null) { $filters['company']=$company; }
        $base=$this->report->base($user,$filters);
        $open=$this->report->open(clone $base);
        $overdue=(clone $open)->whereNotNull('due_at')->where('due_at','<',now());
        $review=(clone $base)->where('issued_by',$user->id)->where('status',Status::AwaitingReview->value);
        $completed=(clone $base)->where('status',Status::Closed->value);
        $eligible=(clone $completed)->whereNotNull('closed_at')->whereNotNull('due_at')->count();
        $ontime=(clone $completed)->whereNotNull('closed_at')->whereNotNull('due_at')->whereColumn('closed_at','<=','due_at')->count();
        $list=$this->report->list($user,$filters);
        $groups=function(string $column,string $relation) use ($base) {
            return (clone $base)->selectRaw("$column, SUM(CASE WHEN status NOT IN ('draft','closed','cancelled') THEN 1 ELSE 0 END) AS open_count,
                SUM(CASE WHEN status NOT IN ('draft','closed','cancelled') AND due_at < ? THEN 1 ELSE 0 END) AS overdue_count,
                SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_count,
                SUM(CASE WHEN status = 'closed' AND closed_at IS NOT NULL AND due_at IS NOT NULL THEN 1 ELSE 0 END) AS eligible_count,
                SUM(CASE WHEN status = 'closed' AND closed_at <= due_at THEN 1 ELSE 0 END) AS ontime_count",[now()])
                ->groupBy($column)->with($relation)->orderByDesc('overdue_count')->get();
        };
        $commission=SecretariatAgendaEntry::whereIn('directive_id',(clone $base)->select('id'))
            ->selectRaw("commission_id,SUM(CASE WHEN state='queued' THEN 1 ELSE 0 END) AS queued_count,
                SUM(CASE WHEN state='attached' THEN 1 ELSE 0 END) AS attached_count,
                SUM(CASE WHEN state='finalized' THEN 1 ELSE 0 END) AS final_count")
            ->groupBy('commission_id')->with('commission')->get();
        $running=(clone $open)->whereIn('status',[Status::Received->value,Status::InProgress->value,Status::Blocked->value,Status::Returned->value]);
        $withoutReport=(clone $running)->whereDoesntHave('events',fn($q)=>$q->whereIn('event_type',['progress_reported','blocker_reported','submitted_for_review']));
        $eventIds=(clone $base)->select('id');
        $returned=ManagementDirectiveEvent::whereIn('directive_id',$eventIds)->where('event_type','returned_for_correction')->count();
        $trend=[];
        for ($offset=6;$offset>=0;--$offset) {
            $day=now()->timezone('Asia/Tehran')->subDays($offset);
            $trend[]=['day'=>\Morilog\Jalali\Jalalian::fromCarbon($day)->format('m/d'),
                'registered'=>(clone $base)->whereBetween('created_at',[$day->copy()->startOfDay(),$day->copy()->endOfDay()])->count(),
                'closed'=>(clone $completed)->whereBetween('closed_at',[$day->copy()->startOfDay(),$day->copy()->endOfDay()])->count()];
        }
        // Keep the denominator explicit: only rows with meaningful timestamps.
        $completion=$this->duration(clone $completed,'issued_at','closed_at');
        $late=$this->duration((clone $completed)->whereColumn('closed_at','>','due_at'),'due_at','closed_at');
        $reviewDuration=$this->duration(clone $completed,'submitted_at','closed_at');
        $latestBlockers=ManagementDirectiveEvent::whereIn('directive_id',(clone $base)->select('id'))->where('event_type','blocker_reported')
            ->whereNotNull('note')->with(['directive','actor'])->latest('id')->limit(15)->get();
        return [
            'registered'=>(clone $base)->count(),
            'cancelled'=>(clone $base)->where('status',Status::Cancelled->value)->count(),
            'draft'=>(clone $base)->where('status',Status::Draft->value)->count(),
            'blocked'=>(clone $open)->where('status',Status::Blocked->value)->count(),
            'awaiting_commission'=>(clone $open)->where('status',Status::AwaitingCommission->value)->count(),
            'awaiting_review'=>(clone $open)->where('status',Status::AwaitingReview->value)->count(),
            'missing_assignee'=>(clone $open)->whereNull('assigned_to')->count(),
            'missing_deadline'=>(clone $open)->whereNull('due_at')->count(),
            'without_report'=>(clone $withoutReport)->count(),
            'returned_events'=>$returned,
            'completion_hours'=>$completion,'delay_hours'=>$late,'review_hours'=>$reviewDuration,
            'trend'=>$trend,'latest_blockers'=>$latestBlockers,
            'open'=>(clone $open)->count(),'new'=>(clone $open)->where('status',Status::Issued->value)->count(),
            'in_progress'=>(clone $open)->where('status',Status::InProgress->value)->count(),
            'overdue'=>(clone $overdue)->count(),'critical'=>(clone $open)->where('priority','critical')->count(),
            'review'=>(clone $review)->count(),'closed'=>(clone $completed)->count(),
            'ontime'=>$ontime,'ontime_denominator'=>$eligible,'ontime_rate'=>$eligible ? round(100*$ontime/$eligible,1) : null,
            'overdue_rows'=>$overdue->with(['assignee','department','issuer'])->orderBy('due_at')->limit(30)->get(),
            'recent'=>(clone $list)->with(['assignee','department','issuer'])->latest('id')->forPage(max(1,$page),50)->get(),
            'matching'=>(clone $list)->count(),
            'by_department'=>$groups('department_id','department'),
            'by_assignee'=>$groups('assigned_to','assignee'),
            'commissions'=>$commission,
            'upcoming'=>(clone $open)->whereBetween('due_at',[now(),now()->addDays(7)])->with('assignee')->orderBy('due_at')->limit(30)->get(),
        ];
    }


    /** Counts only unreceived work assigned to the signed-in member, never other people's work. */
    public function pendingReceiptCount(User $user): int
    {
        return $this->access->visible($user)->where('assigned_to',$user->id)
            ->where('status',Status::Issued->value)->count();
    }

    /** A lightweight, assignment-only worklist; no organizational analytics or report queries. */
    public function employeeInbox(User $user, ?int $company = null, string $filter = 'active', int $page = 1): array
    {
        $base=$this->access->visible($user)->where('assigned_to',$user->id)
            ->when($company !== null,fn(Builder $q)=>$q->where('company_id',$company))
            ->where('status','!=',Status::Draft->value);
        $active=(clone $base)->whereNotIn('status',[Status::Closed->value,Status::Cancelled->value]);
        $running=[Status::Received->value,Status::InProgress->value,Status::Blocked->value,Status::Returned->value];
        $counts=[
            'active'=>(clone $active)->count(),
            'new'=>(clone $active)->where('status',Status::Issued->value)->count(),
            'working'=>(clone $active)->whereIn('status',$running)->count(),
            'review'=>(clone $active)->where('status',Status::AwaitingReview->value)->count(),
            'history'=>(clone $base)->whereIn('status',[Status::Closed->value,Status::Cancelled->value])->count(),
        ];
        $list=match($filter) {
            'new'=>(clone $active)->where('status',Status::Issued->value),
            'working'=>(clone $active)->whereIn('status',$running),
            'review'=>(clone $active)->where('status',Status::AwaitingReview->value),
            'history'=>(clone $base)->whereIn('status',[Status::Closed->value,Status::Cancelled->value]),
            default=>clone $active,
        };
        return ['counts'=>$counts,'matching'=>(clone $list)->count(),
            'rows'=>$list->with(['issuer','company'])
                ->orderByRaw("CASE priority WHEN 'critical' THEN 0 WHEN 'urgent' THEN 1 WHEN 'important' THEN 2 ELSE 3 END")
                ->orderByRaw("CASE WHEN due_at IS NULL THEN 1 ELSE 0 END")->orderBy('due_at')
                ->orderByRaw("CASE WHEN status='issued' THEN 0 ELSE 1 END")->orderByDesc('id')
                ->forPage(max(1,$page),20)->get()];
    }

    /** SQLite CI and MySQL production use equivalent timestamp arithmetic, not PHP per-row loops. */
    private function duration(Builder $query,string $from,string $to): array
    {
        $query->whereNotNull($from)->whereNotNull($to)->whereColumn($to,'>=',$from);
        $driver=DB::connection()->getDriverName();
        $delta=$driver==='sqlite'?"(julianday($to)-julianday($from))*24":"TIMESTAMPDIFF(SECOND,$from,$to)/3600";
        $row=$query->selectRaw("COUNT(*) as n, AVG($delta) as hours")->first();
        return ['n'=>(int)($row?->n??0),'hours'=>$row?->hours===null?null:round((float)$row->hours,1)];
    }
}
