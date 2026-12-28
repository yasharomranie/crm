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
            ->assertDispatched('secretariat-inbox-changed')->assertSee('شروع یا ادامه کار')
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
}
