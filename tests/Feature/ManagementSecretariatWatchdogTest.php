<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\DirectiveWorkflow;
use App\Domain\ManagementSecretariat\ReminderEngine;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\SecretariatNotificationOutbox;
use App\Models\SecretariatNotificationSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ManagementSecretariatWatchdogTest extends TestCase
{
    use RefreshDatabase;
    public function test_stale_report_and_inactive_assignee_are_alerted_to_responsible_people(): void
    {
        $now=Carbon::parse('2026-12-27 10:00:00','Asia/Tehran');
        $this->travelTo($now);
        $company=Company::factory()->create();
        $chair=User::factory()->create(['is_active'=>true]);
        $worker=User::factory()->create(['is_active'=>true]);
        foreach ([[$chair,SecretariatRole::Chair],[$worker,SecretariatRole::Executor]] as [$u,$role]){
            SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        }
        $directive=app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$worker->id,'title'=>'آزمون','description'=>'شرح','expected_result'=>'نتیجه','due_at'=>$now->copy()->addDays(5)->toDateTimeString(),'priority'=>'normal'],true);
        $flow=app(DirectiveWorkflow::class);$flow->receive($worker,$directive);$flow->start($worker,$directive);
        SecretariatNotificationSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'database_enabled'=>true,'escalation_hours'=>24]);
        Notification::fake();
        $engine=app(ReminderEngine::class);
        $tomorrow=$now->copy()->addDay()->addMinute();$this->travelTo($tomorrow);
        $this->assertSame(2,$engine->scan($tomorrow));
        $this->assertSame(1,SecretariatNotificationOutbox::where('kind','stale_report')->count());
        $this->assertSame($worker->id,SecretariatNotificationOutbox::where('kind','stale_report')->firstOrFail()->recipient_id);
        $this->assertSame(1,SecretariatNotificationOutbox::where('kind','stale_report_escalation')->count());
        $this->assertSame($chair->id,SecretariatNotificationOutbox::where('kind','stale_report_escalation')->firstOrFail()->recipient_id);
        $worker->forceFill(['is_active'=>false])->save();
        $this->assertSame(1,$engine->scan($tomorrow));
        $this->assertSame($chair->id,SecretariatNotificationOutbox::where('kind','inactive_assignee')->firstOrFail()->recipient_id);
        $this->assertSame(2,SecretariatNotificationOutbox::whereIn('kind',['stale_report','stale_report_escalation'])->where('state','skipped')->count());
        $this->assertSame(1,$engine->dispatch($tomorrow));
        $this->assertSame(1,SecretariatNotificationOutbox::where('kind','stale_report')->where('state','skipped')->count());
        $this->assertSame(1,SecretariatNotificationOutbox::where('kind','stale_report_escalation')->where('state','skipped')->count());
        $this->assertSame(1,SecretariatNotificationOutbox::where('kind','inactive_assignee')->where('state','accepted')->count());
        $this->assertSame(0,$engine->scan($tomorrow));
        $this->assertSame(0,$engine->dispatch($tomorrow));
        $this->travelBack();
    }
}
