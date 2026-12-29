<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\SecretariatConversation;
use App\Domain\ManagementSecretariat\SecretariatReportScheduler;
use App\Enums\SecretariatRole;
use App\Filament\Pages\ManagementSecretariatAssistant;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\SecretariatReportSchedule;
use App\Models\SecretariatNotificationOutbox;
use App\Models\User;
use App\Notifications\SecretariatReportReady;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ManagementSecretariatAgentConversationTest extends TestCase
{
    use RefreshDatabase;
    private function member(Company $company,SecretariatRole $role): User
    {
        $user=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>$role,'is_active'=>true]);
        return $user;
    }

    public function test_schedule_is_created_only_after_explicit_confirmation_and_not_duplicated(): void
    {
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $this->actingAs($chair);
        Notification::fake();
        $component=Livewire::test(ManagementSecretariatAssistant::class)
            ->set('company',$company->id)->call('quickQuestion','daily')->assertSee('پیش‌نمایش عملیات واقعی');
        $this->assertSame(0,SecretariatReportSchedule::where('user_id',$chair->id)->count());
        $component->call('cancelDailyReport');
        $this->assertSame(0,SecretariatReportSchedule::where('user_id',$chair->id)->count());
        $component->call('quickQuestion','daily')->call('confirmDailyReport')->assertSee('ثبت و فعال شد');
        $schedule=SecretariatReportSchedule::where('user_id',$chair->id)->sole();
        $this->assertFalse($schedule->bale_enabled);
        $this->assertFalse($schedule->include_ai);
        $component->call('quickQuestion','daily')->call('confirmDailyReport')->assertSee('برنامه تکراری ثبت نشد');
        $this->assertSame(1,SecretariatReportSchedule::where('user_id',$chair->id)->count());
        Notification::assertNothingSent();
        $at=now()->timezone('Asia/Tehran')->setTime(8,10);
        $service=app(SecretariatReportScheduler::class);
        $this->assertSame(1,$service->run($at));
        $this->assertSame(0,$service->run($at));
        Notification::assertSentToTimes($chair,SecretariatReportReady::class,1);
    }

    public function test_manual_internal_followup_rechecks_scope_and_is_once_per_day(): void
    {
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $executor=$this->member($company,SecretariatRole::Executor);
        $directive=app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$executor->id,'title'=>'آزمون پیگیری','description'=>'شرح','expected_result'=>'نتیجه','due_at'=>now()->addDay()->toDateTimeString(),'priority'=>'normal'],true);
        \App\Models\SecretariatNotificationSetting::forceCreate(['company_id'=>$company->id,'is_enabled'=>true,'database_enabled'=>true,'quiet_ends_at'=>'00:00','quiet_starts_at'=>'23:59','working_days'=>[0,1,2,3,4,5,6]]);
        Notification::fake();
        $service=app(\App\Domain\ManagementSecretariat\SecretariatAgentFollowup::class);
        $preview=$service->preview($chair,$company->id,$directive->public_id);
        Notification::assertNothingSent();
        $this->assertTrue($service->send($chair,$company->id,$preview));
        $this->assertFalse($service->send($chair,$company->id,$preview));
        Notification::assertSentToTimes($executor,\App\Notifications\SecretariatDirectiveReminder::class,1);
        $this->assertSame(1,$directive->events()->where('event_type','manual_followup_requested')->count());
        try {$service->preview($executor,$company->id,$directive->public_id);$this->fail('executor must not send');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $error){$this->assertSame(403,$error->getStatusCode());}
    }

    public function test_operations_are_restricted_to_visible_directives_not_other_employees(): void
    {
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $one=$this->member($company,SecretariatRole::Executor);
        $two=$this->member($company,SecretariatRole::Executor);
        foreach ([$one,$two] as $user) {
            $directive=app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$user->id,'title'=>'آزمون خصوصی','description'=>'شرح','expected_result'=>'نتیجه','due_at'=>now()->addDay()->toDateTimeString(),'priority'=>'normal','confidential'=>true],true);
            SecretariatNotificationOutbox::forceCreate(['directive_id'=>$directive->id,'recipient_id'=>$user->id,'channel'=>'database','kind'=>'assigned','window_key'=>'event:original','fingerprint'=>hash('sha256','agent-'.$user->id),'state'=>'accepted','resolved_at'=>now()]);
        }
        $agent=app(SecretariatConversation::class);
        $this->assertSame(1,$agent->operations($one,$company->id)['counts']['accepted']);
        $this->assertSame(2,$agent->operations($chair,$company->id)['counts']['accepted']);
    }
    public function test_colloquial_tell_me_question_is_read_only_not_external_action(): void
    {
        $agent=app(SecretariatConversation::class);
        foreach (['کارهای عقب افتاده رو بگو','وضعیت کارهای معوق را به من بگو','کارهای بحرانی رو بگو'] as $question) {
            $this->assertSame('report',$agent->interpret($question,null,'all')['mode']);
        }
        foreach (['به مدیر وضعیت کارهای معوق را بگو','دستور جدید ثبت کن و وضعیت گزارش رو بگو','گزارش امروز رو بفرست'] as $question) {
            $this->assertSame('action',$agent->interpret($question,null,'all')['mode']);
        }
    }

}
