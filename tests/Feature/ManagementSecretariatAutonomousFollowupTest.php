<?php
namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\DirectiveWorkflow;
use App\Domain\ManagementSecretariat\ReminderEngine;
use App\Domain\ManagementSecretariat\SecretariatFollowupDesk;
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

final class ManagementSecretariatAutonomousFollowupTest extends TestCase
{
    use RefreshDatabase;
    private function member(Company $company,SecretariatRole $role): User
    {
        $u=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        return $u;
    }
    public function test_automatic_receipt_followup_escalation_and_stop_after_response(): void
    {
        $at=Carbon::parse('2026-12-28 08:00:00','Asia/Tehran');
        $this->travelTo($at); Notification::fake();
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $worker=$this->member($company,SecretariatRole::Executor);
        $directive=app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$worker->id,'title'=>'آزمون پیگیری مستقل','description'=>'شرح','expected_result'=>'نتیجه','due_at'=>$at->copy()->addDays(3)->toDateTimeString(),'priority'=>'normal'],true);
        SecretariatNotificationSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'database_enabled'=>true,'push_enabled'=>false,'sms_enabled'=>false,'escalation_hours'=>8,'quiet_ends_at'=>'00:00','quiet_starts_at'=>'23:59','working_days'=>[0,1,2,3,4,5,6]]);
        $engine=app(ReminderEngine::class);
        $this->assertSame(1,$engine->scan($at));
        $this->assertSame(1,$engine->dispatch($at));
        $this->travelTo($at->copy()->addHours(4));
        $this->assertSame(1,$engine->scan(now()));
        $this->assertSame(0,$engine->scan(now()));
        $this->assertSame(1,$engine->dispatch(now()));
        Notification::assertSentTo($worker,SecretariatDirectiveReminder::class,fn($n)=>$n->kind==='receipt_followup');
        $this->travelTo($at->copy()->addHours(8));
        $this->assertSame(1,$engine->scan(now()));
        $this->assertSame(1,$engine->dispatch(now()));
        Notification::assertSentTo($chair,SecretariatDirectiveReminder::class,fn($n)=>$n->kind==='unreceived');
        $this->assertSame(1,SecretariatNotificationOutbox::where('kind','receipt_followup')->count());
        $directive=app(DirectiveWorkflow::class)->receive($worker,$directive);
        $this->assertSame(0,$engine->scan(now()));
        $this->assertSame(0,$engine->dispatch(now()));
        $summary=app(SecretariatFollowupDesk::class)->snapshot($chair,$company->id);
        $this->assertSame(3,$summary['counts']['agent_accepted']);
        $this->assertSame('received',$summary['cases'][0]['response_kind']);
        $this->assertFalse(in_array('پیگیری اعلام دریافت',$summary['cases'][0]['planned'],true));
        $workerSummary=app(SecretariatFollowupDesk::class)->dailyCounts($worker,$company->id);
        $this->assertSame(2,$workerSummary['agent_accepted']);
        $scheduler=app(\App\Domain\ManagementSecretariat\SecretariatReportScheduler::class);
        $schedule=$scheduler->save($chair,$company->id,['name'=>'گزارش اقدامات دبیر','focus'=>'all','period'=>'all','frequency'=>'daily','day_of_week'=>6,'jalali_day'=>1,'time'=>'16:00','is_active'=>true]);
        $this->assertSame(1,$scheduler->run(now()));
        $this->assertSame(3,$schedule->runs()->sole()->metrics['agent_accepted']);
        $this->assertSame(0,$scheduler->run(now()));
        $this->travelBack();
    }

    public function test_blocker_goes_to_management_and_pending_reminder_is_suppressed_after_response(): void
    {
        $at=Carbon::parse('2026-12-28 08:00:00','Asia/Tehran');
        $this->travelTo($at);Notification::fake();
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $worker=$this->member($company,SecretariatRole::Executor);
        $directive=app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$worker->id,'title'=>'آزمون مانع','description'=>'شرح','expected_result'=>'نتیجه','due_at'=>$at->copy()->addDays(3)->toDateTimeString(),'priority'=>'normal'],true);
        SecretariatNotificationSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'database_enabled'=>true,'escalation_hours'=>8,'quiet_ends_at'=>'00:00','quiet_starts_at'=>'23:59','working_days'=>[0,1,2,3,4,5,6]]);
        $flow=app(DirectiveWorkflow::class);$engine=app(ReminderEngine::class);
        $directive=$flow->receive($worker,$directive);$directive=$flow->start($worker,$directive);
        $this->travelTo($at->copy()->addHours(4));
        $this->assertSame(1,$engine->scan(now()));
        $directive=$flow->report($worker,$directive,'مانع واقعی آزمایشی',20,true);
        $this->assertSame(0,$engine->dispatch(now()));
        $this->assertSame('skipped',SecretariatNotificationOutbox::where('kind','stale_report')->sole()->state);
        $this->assertSame(1,$engine->scan(now()));
        $this->assertSame(1,$engine->dispatch(now()));
        Notification::assertSentTo($chair,SecretariatDirectiveReminder::class,fn($n)=>$n->kind==='blocked_review');
        Notification::assertNotSentTo($worker,SecretariatDirectiveReminder::class);
        $this->travelBack();
    }

    public function test_full_secretary_pilot_from_natural_delegation_through_autonomous_followup_to_manager_close(): void
    {
        $at=Carbon::parse('2026-12-28 08:00:00','Asia/Tehran');
        $this->travelTo($at);
        Notification::fake();
        \Illuminate\Support\Facades\Storage::fake('local');
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $worker=$this->member($company,SecretariatRole::Executor);
        $worker->forceFill(['name'=>'رضا احمدی'])->save();
        SecretariatNotificationSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'database_enabled'=>true,'push_enabled'=>false,'sms_enabled'=>false,'escalation_hours'=>8,'quiet_ends_at'=>'00:00','quiet_starts_at'=>'23:59','working_days'=>[0,1,2,3,4,5,6]]);
        $this->actingAs($chair);
        $p=\Livewire\Livewire::test(\App\Filament\Pages\ManagementSecretariatAssistant::class);
        $p->set('question','به رضا احمدی بگو گزارش تجهیزات را آماده کند تا پس فردا ساعت ۱۶')->call('ask')->assertSee('معیار تحویل');
        $p->set('question','فایل گزارش تجهیزات با بررسی کامل')->call('ask')->assertSee('اولویت دستور');
        $p->call('selectDirectiveOption','priority','normal')->assertSee('تأیید نهایی و ثبت دستور');
        $this->assertSame(0,\App\Models\ManagementDirective::count());
        $p->call('confirmDirective')->assertSee('دستور واقعاً صادر شد');
        $record=\App\Models\ManagementDirective::sole();
        $engine=app(ReminderEngine::class);
        $this->assertSame(1,$engine->scan(now()));
        $this->assertSame(0,$engine->scan(now()));
        $this->assertSame(1,$engine->dispatch(now()));
        Notification::assertSentTo($worker,SecretariatDirectiveReminder::class,fn($n)=>$n->kind==='assigned');
        $this->actingAs($worker);
        $w=\Livewire\Livewire::test(\App\Filament\Pages\ManagementSecretariatAssistant::class);
        $w->set('question','دریافت دستور: '.$record->public_id)->call('ask')->call('confirmWork');
        $w->set('question','شروع دستور: '.$record->public_id)->call('ask')->call('confirmWork');
        $this->assertSame('in_progress',$record->fresh()->status->value);
        // No manager prompt is needed for either the follow-up or escalation.
        $this->travelTo($at->copy()->addHours(4));
        $this->assertSame(1,$engine->scan(now()));
        $this->assertSame(0,$engine->scan(now()));
        $this->assertSame(1,$engine->dispatch(now()));
        Notification::assertSentTo($worker,SecretariatDirectiveReminder::class,fn($n)=>$n->kind==='stale_report');
        $this->travelTo($at->copy()->addHours(8));
        $this->assertSame(1,$engine->scan(now()));
        $this->assertSame(1,$engine->dispatch(now()));
        Notification::assertSentTo($chair,SecretariatDirectiveReminder::class,fn($n)=>$n->kind==='stale_report_escalation');
        $w->set('question','گزارش پیشرفت دستور: '.$record->public_id.'؛ درصد: ۸۰؛ گزارش: بررسی انجام شد')->call('ask')->call('confirmWork');
        $w->set('question','ارسال نتیجه دستور: '.$record->public_id)->call('ask');
        $w->set('workEvidence',\Illuminate\Http\UploadedFile::fake()->create('result.pdf',20,'application/pdf'))->call('attachWorkEvidence');
        $w->set('question','نتیجه مستند آماده است')->call('ask')->call('confirmWork');
        $this->assertSame('awaiting_review',$record->fresh()->status->value);
        $this->assertSame(1,$record->attachments()->count());
        $this->assertSame(1,$engine->scan(now()));
        $this->assertSame(1,$engine->dispatch(now()));
        Notification::assertSentTo($chair,SecretariatDirectiveReminder::class,fn($n)=>$n->kind==='review');
        $this->actingAs($chair);
        $m=\Livewire\Livewire::test(\App\Filament\Pages\ManagementSecretariatAssistant::class);
        $m->set('question','تأیید نهایی دستور: '.$record->public_id.'؛ شرح: بررسی و تأیید شد')->call('ask')->call('confirmWork');
        $this->assertSame('closed',$record->fresh()->status->value);
        $this->assertSame(0,$engine->scan(now()));
        $this->assertSame(0,$engine->dispatch(now()));
        $this->assertSame(4,SecretariatNotificationOutbox::where('directive_id',$record->id)->count());
        $this->assertSame(0,SecretariatNotificationOutbox::where('directive_id',$record->id)->where('channel','!=','database')->count());
        foreach(['issued','received','started','progress_reported','attachment_uploaded','submitted_for_review','closed'] as $event)$this->assertSame(1,$record->events()->where('event_type',$event)->count(),$event);
        $this->travelBack();
    }
}
