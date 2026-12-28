<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\DirectiveDashboard;
use App\Domain\ManagementSecretariat\DirectiveWorkflow;
use App\Enums\SecretariatRole;
use App\Filament\Pages\ManagementSecretariatDashboard;
use App\Livewire\SecretariatNavigationIndicator;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ManagementSecretariatEmployeeInboxTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company, SecretariatRole $role): User
    {
        $user=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>$role,'is_active'=>true]);
        return $user;
    }

    private function issue(Company $company, User $chair, User $worker, string $title, string $priority='normal')
    {
        return app(DirectiveCreator::class)->create($chair,[
            'company_id'=>$company->id,'assigned_to'=>$worker->id,'title'=>$title,
            'description'=>'شرح آزمون','expected_result'=>'نتیجه','priority'=>$priority,
            'due_at'=>now()->addDay()->toDateTimeString(),
        ],true);
    }

    public function test_worker_view_counts_only_own_assignments_and_opens_detail_with_scroll_event(): void
    {
        $company=Company::factory()->create();
        $other=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $worker=$this->member($company,SecretariatRole::Executor);
        $peer=$this->member($company,SecretariatRole::Executor);
        $otherChair=$this->member($other,SecretariatRole::Chair);
        $otherWorker=$this->member($other,SecretariatRole::Executor);
        $normal=$this->issue($company,$chair,$worker,'دستور عادی من');
        $critical=$this->issue($company,$chair,$worker,'دستور بحرانی من','critical');
        $peerDirective=$this->issue($company,$chair,$peer,'دستور خصوصی همکار');
        $this->issue($other,$otherChair,$otherWorker,'دستور سازمان دیگر');
        $this->actingAs($worker);
        $service=app(DirectiveDashboard::class);
        $inbox=$service->employeeInbox($worker);
        $this->assertSame(2,$inbox['counts']['new']);
        $this->assertSame([$critical->id,$normal->id],$inbox['rows']->pluck('id')->all());
        $this->assertSame(2,ManagementSecretariatDashboard::pendingNavigationCount());
        $this->assertSame('دستورهای من',ManagementSecretariatDashboard::getNavigationLabel());
        $this->assertCount(0,$service->employeeInbox($worker,$other->id)['rows']);
        Livewire::test(SecretariatNavigationIndicator::class)->assertSeeHtml('data-secretariat-count="2"');
        Livewire::test(ManagementSecretariatDashboard::class)
            ->assertSee('دستورهای من')->assertSee('دستور بحرانی من')->assertDontSee('دستور خصوصی همکار')
            ->assertDontSee('دستور سازمان دیگر')->assertDontSee('عملکرد واحدها')->assertDontSee('فیلتر و خروجی گزارش')
            ->call('openDirective',$critical->public_id)
            ->assertDispatched('secretariat-directive-opened')->assertSeeHtml('id="secretariat-directive-detail"')
            ->assertSee('اعلام دریافت')->call('perform','receive')
            ->assertDispatched('secretariat-inbox-changed')->assertSee('شروع کار')
            ->call('closeDirective')->assertDontSeeHtml('id="secretariat-directive-detail"')
            ->call('setInboxFilter','new')->assertSee('دستور عادی من')->assertDontSee('دستور بحرانی من');
        $this->assertSame(1,ManagementSecretariatDashboard::pendingNavigationCount());
        Livewire::test(SecretariatNavigationIndicator::class)->assertSeeHtml('data-secretariat-count="1"');
        Livewire::test(ManagementSecretariatDashboard::class)->call('openDirective',$peerDirective->public_id)->assertStatus(404);
        SecretariatMembership::where('company_id',$company->id)->where('user_id',$worker->id)->update(['is_active'=>false]);
        $this->assertSame(0,$service->pendingReceiptCount($worker));
    }

    public function test_manager_keeps_full_dashboard_without_counting_staff_unreceived_work_as_own(): void
    {
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $worker=$this->member($company,SecretariatRole::Executor);
        $this->issue($company,$chair,$worker,'دستور مدیریتی');
        $this->actingAs($chair);
        $this->assertSame('داشبورد مدیریتی',ManagementSecretariatDashboard::getNavigationLabel());
        $this->assertSame(0,ManagementSecretariatDashboard::pendingNavigationCount());
        Livewire::test(ManagementSecretariatDashboard::class)
            ->assertSee('عملکرد واحدها')->assertSee('فیلتر و خروجی گزارش')->assertSee('دستور مدیریتی');
    }

    public function test_worker_form_exposes_required_report_and_preserves_extension_reason_separately(): void
    {
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $worker=$this->member($company,SecretariatRole::Executor);
        $directive=$this->issue($company,$chair,$worker,'آزمون رابط فرم دستور');
        $this->actingAs($worker);
        $component=Livewire::test(ManagementSecretariatDashboard::class)->call('openDirective',$directive->public_id)
            ->assertSeeHtml('data-worker-directive-form')->assertSee('اعلام دریافت')
            ->assertDontSeeHtml('id="management-note"')->call('perform','receive')
            ->assertSee('شروع کار')->call('perform','start')
            ->assertSee('متن گزارش یا دلیل اقدام')->assertSee('الزامی')->assertSeeHtml('id="management-note"')
            ->call('perform','submit')->assertHasErrors(['note'=>'required'])
            ->assertSee('متن گزارش یا دلیل اقدام را وارد کنید.');
        $this->assertSame('in_progress',$directive->fresh()->status->value);
        $due=\Morilog\Jalali\Jalalian::fromCarbon(now()->timezone('Asia/Tehran')->addDays(3))->format('Y/m/d').' 12:30';
        $component->set('note','متن گزارش پیش‌نویس')->set('newDue',$due)
            ->call('requestEmployeeExtension')->assertHasErrors(['extensionNote'=>'required'])
            ->assertSee('دلیل درخواست تمدید را بنویسید.')
            ->set('extensionNote','دلیل تمدید آزمایشی')->call('requestEmployeeExtension')
            ->assertHasNoErrors()->assertSet('note','متن گزارش پیش‌نویس')->assertSet('extensionNote','');
        $this->assertSame(1,$directive->events()->where('event_type','extension_requested')->count());
        $component->set('progress',45)->call('perform','report')->assertHasNoErrors()
            ->set('note','گزارش تکمیل آزمایشی')->call('perform','submit')->assertHasNoErrors()
            ->assertSee('گزارش شما ارسال شده است')->assertDontSeeHtml('id="management-note"');
        $this->assertSame('awaiting_review',$directive->fresh()->status->value);
        $this->assertSame(100,$directive->fresh()->progress);
    }


    public function test_manager_sees_latest_submission_and_required_decision_note_before_closing(): void
    {
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $worker=$this->member($company,SecretariatRole::Executor);
        $directive=$this->issue($company,$chair,$worker,'آزمون بررسی مدیر');
        $flow=app(DirectiveWorkflow::class);
        $directive=$flow->receive($worker,$directive);
        $directive=$flow->start($worker,$directive);
        $directive=$flow->submit($worker,$directive,'نتیجه مستند برای تصمیم مدیر');
        $this->actingAs($chair);
        Livewire::test(\App\Filament\Pages\ManagementDirectiveCreate::class)
            ->assertSee('۱. سازمان و نحوه ارجاع')->assertSee('۲. شرح کار و معیار تحویل')
            ->assertSee('۳. مسئولیت، اولویت و مهلت')->assertSee('هنگام صدور مستقیم الزامی');
        Livewire::test(ManagementSecretariatDashboard::class)->call('openDirective',$directive->public_id)
            ->assertSeeHtml('data-manager-directive-form')
            ->assertSee('آخرین گزارش تحویل کار برای بررسی مدیر')->assertSee('نتیجه مستند برای تصمیم مدیر')
            ->assertSee('تأیید نهایی و مختومه کردن')->assertSee('برای این اقدامات الزامی')
            ->call('perform','close')->assertHasErrors(['note'=>'required'])
            ->assertSee('متن گزارش یا دلیل اقدام را وارد کنید.')
            ->set('note','گزارش مدیر بررسی و تأیید شد')->call('perform','close')->assertHasNoErrors();
        $this->assertSame('closed',$directive->fresh()->status->value);
    }

}
