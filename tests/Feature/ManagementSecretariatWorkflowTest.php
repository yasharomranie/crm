<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\DirectiveWorkflow;
use App\Enums\ManagementDirectiveStatus as Status;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ManagementSecretariatWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company, SecretariatRole $role): User
    {
        $user = User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>$role,'is_active'=>true]);
        return $user;
    }

    public function test_livewire_extension_uses_jalali_text_input_and_records_request(): void
    {
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $worker=$this->member($company,SecretariatRole::Executor);
        $directive=app(DirectiveCreator::class)->create($chair,[
            'company_id'=>$company->id,'assigned_to'=>$worker->id,'title'=>'آزمون تمدید',
            'description'=>'شرح','expected_result'=>'نتیجه','priority'=>'normal','due_at'=>now()->addDay()->toDateTimeString(),
        ],true);
        $previous=$directive->due_at->toIso8601String();
        $date=now()->timezone('Asia/Tehran')->addDays(3);
        $due=\Morilog\Jalali\Jalalian::fromCarbon($date)->format('Y/m/d').' 12:30';
        $this->actingAs($worker);
        \Livewire\Livewire::test(\App\Filament\Pages\ManagementSecretariatDashboard::class)
            ->call('openDirective',$directive->public_id)
            ->assertSeeHtml('id="management-due" type="text"')
            ->set('note','زمان بیشتری لازم است.')
            ->set('newDue','تاریخ نامعتبر')
            ->call('perform','extend')
            ->assertHasErrors(['newDue'])
            ->assertSee('تاریخ و ساعت شمسی معتبر')
            ->set('newDue',$due)
            ->call('perform','extend')
            ->assertHasNoErrors();
        $this->assertSame(1,$directive->events()->where('event_type','extension_requested')->count());
        $this->assertSame($previous,$directive->fresh()->due_at->toIso8601String());
    }

    public function test_worker_submits_issuer_only_approves_and_returns_preserve_history(): void
    {
        $company = Company::factory()->create();
        $chair = $this->member($company,SecretariatRole::Chair);
        $manager = $this->member($company,SecretariatRole::InternalManager);
        $worker = $this->member($company,SecretariatRole::Executor);
        $directive = app(DirectiveCreator::class)->create($chair, [
            'company_id'=>$company->id,'assigned_to'=>$worker->id,'supervisor_id'=>$manager->id,
            'title'=>'آزمون','description'=>'شرح','expected_result'=>'نتیجه مستند','priority'=>'important','due_at'=>now()->addDay()->toDateTimeString(),
        ],true);
        $flow = app(DirectiveWorkflow::class);
        $directive = $flow->receive($worker,$directive);
        $directive = $flow->start($worker,$directive);
        $directive = $flow->report($worker,$directive,'گزارش نخست',42);
        $this->assertSame(42,$directive->progress);
        $directive = $flow->requestExtension($worker,$directive,now()->addDays(2)->toDateTimeString(),'نیاز به زمان');
        $this->assertSame(Status::InProgress,$directive->status);
        $this->assertSame(1,$directive->events()->where('event_type','extension_requested')->count());
        $directive = $flow->submit($worker,$directive,'گزارش نهایی');
        $this->assertSame(Status::AwaitingReview,$directive->status);
        try {
            $flow->review($manager,$directive,true,'تأیید غیرمجاز');
            $this->fail('Supervisor cannot close a chair instruction.');
        } catch (HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        $directive = $flow->review($manager,$directive,false,'اصلاح گزارش');
        $this->assertSame(Status::Returned,$directive->status);
        $directive = $flow->start($worker,$directive);
        $directive = $flow->submit($worker,$directive,'گزارش تکمیلی');
        $directive = $flow->review($chair,$directive,true,'تأیید نهایی');
        $this->assertSame(Status::Closed,$directive->status);
        $this->assertNotNull($directive->closed_at);
        $this->assertSame(2,$directive->events()->where('event_type','submitted_for_review')->count());
        $this->assertSame(1,$directive->events()->where('event_type','closed')->count());
    }
}
