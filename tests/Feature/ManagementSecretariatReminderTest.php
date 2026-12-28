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
use App\Notifications\SecretariatDirectiveReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ManagementSecretariatReminderTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company,SecretariatRole $role): User
    {
        $u=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        return $u;
    }

    public function test_default_off_idempotent_assignment_and_stale_review_suppression(): void
    {
        Notification::fake();
        $now=Carbon::parse('2026-12-27 10:00:00','Asia/Tehran');
        $this->travelTo($now);
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $employee=$this->member($company,SecretariatRole::Executor);
        $directive=app(DirectiveCreator::class)->create($chair,[
            'company_id'=>$company->id,'assigned_to'=>$employee->id,'title'=>'محرمانه مصنوعی','description'=>'شرح','expected_result'=>'نتیجه',
            'priority'=>'urgent','due_at'=>$now->copy()->addDays(3)->toIso8601String(),'confidential'=>true,
        ],true);
        $engine=app(ReminderEngine::class);
        $this->assertSame(0,$engine->scan($now));
        $setting=SecretariatNotificationSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'database_enabled'=>true,'push_enabled'=>false]);
        $this->assertSame(1,$engine->scan($now));
        $this->assertSame(0,$engine->scan($now));
        $this->assertSame(1,$engine->dispatch($now));
        $this->assertSame(0,$engine->dispatch($now));
        Notification::assertSentTo($employee,SecretariatDirectiveReminder::class,fn($notification)=>$notification->kind==='assigned');
        Notification::assertNotSentTo($chair,SecretariatDirectiveReminder::class);
        $this->assertSame('accepted',SecretariatNotificationOutbox::sole()->state);

        $flow=app(DirectiveWorkflow::class);
        $directive=$flow->receive($employee,$directive);
        $directive=$flow->start($employee,$directive);
        $directive=$flow->submit($employee,$directive,'گزارش');
        $this->assertSame(1,$engine->scan($now));
        $directive=$flow->review($chair,$directive,true,'تأیید نهایی');
        $this->assertSame(0,$engine->dispatch($now));
        $this->assertSame('skipped',SecretariatNotificationOutbox::where('kind','review')->sole()->state);
        $this->assertSame(0,$engine->scan($now));
        Notification::assertNotSentTo($chair,SecretariatDirectiveReminder::class);
        $this->travelBack();
    }
}
