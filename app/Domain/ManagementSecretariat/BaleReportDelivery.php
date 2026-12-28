<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\SecretariatBaleLink as Link;
use App\Models\SecretariatBaleReportOutbox as Outbox;
use App\Models\SecretariatBaleSetting as Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BaleReportDelivery
{
    public function __construct(private readonly BaleApi $api,private readonly SecretariatBaleBinding $binding,private readonly SecretariatAssistant $assistant) {}

    private function target(Outbox $row): ?array
    {
        $run=$row->run()->with('schedule')->first();
        $schedule=$run?->schedule;
        if (! $schedule?->is_active || ! $schedule->bale_enabled || $run->status!=='generated' || $row->created_at->lt(now()->subDay())) { return null; }
        $setting=Setting::where('company_id',$schedule->company_id)->where('is_enabled',true)->first();
        $link=Link::where('company_id',$schedule->company_id)->where('user_id',$schedule->user_id)->where('reports_enabled',true)->whereNotNull('confirmed_at')->first();
        if (! $setting || ! $link?->chat_id || ! $link->bale_user_id) { return null; }
        $user=$this->binding->recipient($setting,$link->chat_id,$link->bale_user_id);
        $filters=$user?app(SecretariatReportScheduler::class)->filters($schedule,$user):null;
        $hash=$user?app(SecretariatReportScheduler::class)->scopeHash($schedule,$user):null;
        return $user && (int)$user->id===(int)$schedule->user_id && $filters!==null && $hash!==null && $run->scope_hash===$hash?[$setting,$link,$user,$schedule,$filters]:null;
    }

    /** At most one outbound attempt per report. No external delivery if consent or scope is revoked. */
    public function dispatch(int $limit=50): int
    {
        if (! Schema::hasTable('secretariat_bale_report_outbox')) { return 0; }
        Outbox::where('state','sending')->where('claimed_at','<',now()->subMinutes(20))->update(['state'=>'uncertain','resolved_at'=>now()]);
        $count=0;
        foreach (Outbox::where('state','pending')->oldest('id')->limit(min(100,max(1,$limit)))->pluck('id') as $id) {
            $row=DB::transaction(function () use ($id): ?Outbox {
                $row=Outbox::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($row->state!=='pending') { return null; }
                $analysis=$row->run?->analysis;
                if ($analysis && in_array($analysis->state,['pending','processing'],true) && $row->created_at->gt(now()->subMinutes(15))) { return null; }
                if (! $this->target($row)) {
                    $row->forceFill(['state'=>'skipped','resolved_at'=>now()])->save();return null;
                }
                $row->forceFill(['state'=>'sending','claimed_at'=>now()])->save();
                return $row;
            });
            if (! $row) { continue; }
            try {
                $target=$this->target($row);
                if (! $target) { $row->forceFill(['state'=>'skipped','resolved_at'=>now()])->save();continue; }
                [$setting,$link,$user,$schedule,$filters]=$target;
                $result=$this->assistant->evidence($user,(int)$setting->company_id,SecretariatReportScheduler::QUESTIONS[$schedule->focus],$filters);
                // Fresh evidence only. No raw titles, names, report notes, or historical-scope snapshot.
                $text="گزارش زمان‌بندی‌شده دبیرخانه (آمار به‌روز)\n".$result['summary']."\nدارای مانع: ".$result['metrics']['blocked']."\nدر صف کمیسیون: ".$result['metrics']['agenda_queued'];
                $analysis=$row->run?->analysis;
                $role=app(DirectiveAccess::class)->membership($user,(int)$setting->company_id)?->role->value;
                if ($schedule->include_ai && $analysis?->state==='completed' && $analysis->scope_role===$role && $analysis->resolved_at?->gt(now()->subHour()) && $analysis->suggestion) {
                    $text.="\nپیشنهاد مدل در زمان تولید گزارش (نیازمند قضاوت مدیر):\n".mb_substr($analysis->suggestion,0,1800);
                }
                $fresh=$this->target($row);
                if (! $fresh || $fresh[0]->token_fingerprint!==$setting->token_fingerprint || $fresh[1]->chat_id!==$link->chat_id) {
                    $row->forceFill(['state'=>'skipped','resolved_at'=>now()])->save();continue;
                }
                $ok=$this->api->send($setting,$link->chat_id,$text);
                $row->forceFill(['state'=>$ok?'accepted':'uncertain','resolved_at'=>now()])->save();
                $count+=(int)$ok;
            } catch (\Throwable) {
                $row->forceFill(['state'=>'uncertain','resolved_at'=>now()])->save();
            }
        }
        return $count;
    }
}
