<?php

namespace App\Domain\ManagementSecretariat;

use App\Models\SecretariatReportSchedule as Schedule;
use App\Models\SecretariatReportRun as Run;
use App\Models\User;
use App\Notifications\SecretariatReportReady;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Morilog\Jalali\Jalalian;

final class SecretariatReportScheduler
{
    public const QUESTIONS=['all'=>'خلاصه عملکرد','overdue'=>'دستورهای معوق','critical'=>'دستورهای بحرانی','review_mine'=>'منتظر تأیید','blocked'=>'دارای مانع','commission'=>'وضعیت کمیسیون','upcoming'=>'هفته آینده'];
    public function __construct(private readonly DirectiveAccess $access,private readonly SecretariatAssistant $assistant) {}

    public function save(User $user,int $company,array $input,?int $id=null): Schedule
    {
        abort_unless($this->access->membership($user,$company) && $user->can('management-secretariat-reports.access'),403);
        $data=$this->validateInput($input);
        $choices=$this->assistant->choices($user,$company);
        foreach (['department_id'=>'department','assignee_id'=>'assignee'] as $field=>$relation) {
            if (!empty($data[$field]) && !array_key_exists((int)$data[$field],$choices[$relation])) {
                throw ValidationException::withMessages([$field=>'فیلتر خارج از محدوده دسترسی شماست.']);
            }
        }
        return DB::transaction(function () use ($user,$company,$id,$data): Schedule {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $row=$id?Schedule::where('user_id',$user->id)->where('company_id',$company)->whereKey($id)->lockForUpdate()->firstOrFail():null;
            if ($row) { $row->forceFill($data)->save(); return $row; }
            if (Schedule::where('user_id',$user->id)->count()>=10) {
                throw ValidationException::withMessages(['name'=>'حداکثر ۱۰ برنامه گزارش مجاز است؛ برنامه قبلی را ویرایش کنید.']);
            }
            return Schedule::forceCreate(['user_id'=>$user->id,'company_id'=>$company]+$data);
        });
    }

    public function validateInput(array $input): array
    {
        return Validator::make($input,[
            'name'=>'required|string|max:100','focus'=>'required|in:all,overdue,critical,review_mine,blocked,commission,upcoming',
            'period'=>'required|in:all,today,week,month','frequency'=>'required|in:daily,weekly,monthly',
            'day_of_week'=>'required|integer|min:0|max:6','jalali_day'=>'required|integer|min:1|max:28',
            'time'=>'required|date_format:H:i','is_active'=>'required|boolean','bale_enabled'=>'sometimes|boolean','include_ai'=>'sometimes|boolean','department_id'=>'nullable|integer|min:1','assignee_id'=>'nullable|integer|min:1',
        ])->validate();
    }

    public function filters(Schedule $schedule,User $user): ?array
    {
        if (! $this->access->membership($user,(int)$schedule->company_id)) { return null; }
        $choices=$this->assistant->choices($user,(int)$schedule->company_id);
        if (($schedule->department_id && ! array_key_exists((int)$schedule->department_id,$choices['department']))
            || ($schedule->assignee_id && ! array_key_exists((int)$schedule->assignee_id,$choices['assignee']))) { return null; }
        return ['period'=>$schedule->period,'department'=>$schedule->department_id,'assignee'=>$schedule->assignee_id];
    }

    /** Snapshot scope and settings; queued work must not silently use a different report. */
    public function scopeHash(Schedule $schedule,User $user): ?string
    {
        $member=$this->access->membership($user,(int)$schedule->company_id);
        $filters=$this->filters($schedule,$user);
        if (! $member || $filters===null || ! $user->can('management-secretariat-reports.access')) { return null; }
        return hash('sha256',json_encode([
            (int)$schedule->company_id,(int)$user->id,$member->role->value,$schedule->focus,$filters,
            $schedule->frequency,(int)$schedule->day_of_week,(int)$schedule->jalali_day,$schedule->time,
            (bool)$schedule->is_active,(bool)$schedule->bale_enabled,(bool)$schedule->include_ai,
        ],JSON_THROW_ON_ERROR));
    }

    private function due(Schedule $schedule,Carbon $now): bool
    {
        if (! $schedule->is_active || $now->format('H:i') < $schedule->time) { return false; }
        return match($schedule->frequency) {
            'daily'=>true,
            'weekly'=>$now->dayOfWeek===$schedule->day_of_week,
            'monthly'=>(int)Jalalian::fromCarbon($now)->format('d')===$schedule->jalali_day,
            default=>false,
        };
    }

    public function run(?Carbon $now=null): int
    {
        if (! Schema::hasTable('secretariat_report_schedules')) { return 0; }
        $now=($now??now())->copy()->timezone('Asia/Tehran');
        $count=0;
        Schedule::where('is_active',true)->chunkById(50,function ($schedules) use ($now,&$count): void {
            foreach ($schedules as $candidate) {
                if (! $this->due($candidate,$now)) { continue; }
                $count+=(int)DB::transaction(function () use ($candidate,$now): bool {
                    $schedule=Schedule::whereKey($candidate->id)->lockForUpdate()->firstOrFail();
                    if (! $this->due($schedule,$now) || $schedule->runs()->whereDate('slot_date',$now->toDateString())->exists()) { return false; }
                    $recipient=$schedule->user;
                    if (! $recipient || ! $recipient->can('management-secretariat-reports.access') || ! $this->access->membership($recipient,(int)$schedule->company_id)) {
                        Run::forceCreate(['schedule_id'=>$schedule->id,'slot_date'=>$now->toDateString(),'status'=>'revoked']);
                        return false;
                    }
                    $filters=$this->filters($schedule,$recipient);
                    if ($filters===null) { Run::forceCreate(['schedule_id'=>$schedule->id,'slot_date'=>$now->toDateString(),'status'=>'scope_revoked']); return false; }
                    $scopeHash=$this->scopeHash($schedule,$recipient);
                    if ($scopeHash===null) { Run::forceCreate(['schedule_id'=>$schedule->id,'slot_date'=>$now->toDateString(),'status'=>'scope_revoked']); return false; }
                    $result=$this->assistant->evidence($recipient,(int)$schedule->company_id,self::QUESTIONS[$schedule->focus],$filters);
                    $actions=app(SecretariatFollowupDesk::class)->dailyCounts($recipient,(int)$schedule->company_id,$filters,$now);
                    $run=Run::forceCreate(['schedule_id'=>$schedule->id,'slot_date'=>$now->toDateString(),'status'=>'generated','metrics'=>$result['metrics']+$actions,'scope_hash'=>$scopeHash]);
                    if ($schedule->bale_enabled && Schema::hasTable('secretariat_bale_report_outbox')) {
                        \App\Models\SecretariatBaleReportOutbox::forceCreate(['run_id'=>$run->id,'state'=>'pending']);
                    }
                    if ($schedule->include_ai && Schema::hasTable('secretariat_report_analysis')) {
                        \App\Models\SecretariatReportAnalysis::forceCreate(['run_id'=>$run->id,'state'=>'pending']);
                    }
                    Notification::sendNow($recipient,new SecretariatReportReady);
                    return true;
                });
            }
        });
        return $count;
    }
}
