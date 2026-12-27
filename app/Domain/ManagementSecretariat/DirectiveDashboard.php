<?php

namespace App\Domain\ManagementSecretariat;

use App\Enums\ManagementDirectiveStatus as Status;
use App\Models\SecretariatAgendaEntry;
use App\Models\User;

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
        return [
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
}
