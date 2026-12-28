<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\SecretariatReportAnalysis as Analysis;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SecretariatScheduledAnalysis
{
    public function __construct(private readonly DirectiveAccess $access,private readonly SecretariatAssistant $assistant) {}

    private function scope(Analysis $analysis): ?array
    {
        $run=$analysis->run()->with('schedule.user')->first();$schedule=$run?->schedule;$user=$schedule?->user;
        if (! $schedule?->is_active || ! $schedule->include_ai || $run->status!=='generated' || ! $user?->can('management-secretariat-reports.access') || $analysis->created_at->lt(now()->subDay())) { return null; }
        $member=$this->access->membership($user,(int)$schedule->company_id);
        $filters=app(SecretariatReportScheduler::class)->filters($schedule,$user);
        $hash=$user?app(SecretariatReportScheduler::class)->scopeHash($schedule,$user):null;
        return $member && $filters!==null && $hash!==null && $run->scope_hash===$hash?[$schedule,$user,$member,$filters]:null;
    }

    /** At most one opt-in analysis per generated report. Deterministic report survives any provider failure. */
    public function dispatch(int $limit=25): int
    {
        if (! Schema::hasTable('secretariat_report_analysis')) { return 0; }
        Analysis::where('state','processing')->where('claimed_at','<',now()->subMinutes(20))->update(['state'=>'uncertain','resolved_at'=>now()]);
        $count=0;
        foreach(Analysis::where('state','pending')->oldest('id')->limit(min(100,max(1,$limit)))->pluck('id') as $id) {
            $row=DB::transaction(function () use ($id): ?Analysis {
                $row=Analysis::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($row->state!=='pending') { return null; }
                $scope=$this->scope($row);
                if (! $scope) { $row->forceFill(['state'=>'skipped','resolved_at'=>now()])->save();return null; }
                $row->forceFill(['state'=>'processing','scope_role'=>$scope[2]->role->value,'claimed_at'=>now()])->save();
                return $row;
            });
            if (! $row) { continue; }
            try {
                $scope=$this->scope($row);
                if (! $scope || $scope[2]->role->value!==$row->scope_role) {
                    $row->forceFill(['state'=>'skipped','resolved_at'=>now()])->save();continue;
                }
                [$schedule,$user,$member,$filters]=$scope;
                $result=$this->assistant->analyze($user,(int)$schedule->company_id,SecretariatReportScheduler::QUESTIONS[$schedule->focus],$filters);
                $fresh=$this->scope($row);
                if (! $fresh || $fresh[2]->role->value!==$row->scope_role) { $row->forceFill(['state'=>'skipped','resolved_at'=>now()])->save();continue; }
                $row->forceFill(['state'=>$result['status']==='ai'?'completed':'local','suggestion'=>$result['suggestion']??null,'resolved_at'=>now()])->save();
                $count++;
            } catch (\Throwable) {
                $row->forceFill(['state'=>'uncertain','resolved_at'=>now()])->save();
            }
        }
        return $count;
    }
}
