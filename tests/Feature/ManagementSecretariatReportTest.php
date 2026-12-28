<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Domain\ManagementSecretariat\DirectiveDashboard;
use App\Domain\ManagementSecretariat\DirectiveReportQuery;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Morilog\Jalali\Jalalian;
use Tests\TestCase;

class ManagementSecretariatReportTest extends TestCase
{
    use RefreshDatabase;

    private function member(Company $company,SecretariatRole $role): User
    {
        $u=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$u->id,'role'=>$role,'is_active'=>true]);
        return $u;
    }

    private function create(Company $company,User $chair,User $executor,string $title): void
    {
        app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$executor->id,
            'title'=>$title,'description'=>'شرح','expected_result'=>'نتیجه','due_at'=>now()->addDay()->toDateTimeString(),
            'priority'=>'critical','confidential'=>true],true);
    }

    public function test_report_and_rendered_dashboard_are_scoped_and_export_same_filtered_dataset(): void
    {
        $company=Company::factory()->create();
        $chair=$this->member($company,SecretariatRole::Chair);
        $one=$this->member($company,SecretariatRole::Executor);
        $two=$this->member($company,SecretariatRole::Executor);
        $this->create($company,$chair,$one,'SYNTH-VISIBLE-REPORT');
        $this->create($company,$chair,$two,'SYNTH-PRIVATE-REPORT');
        $filters=['state'=>'critical','period'=>'today'];
        $report=app(DirectiveReportQuery::class);
        $this->assertSame(1,$report->list($one,$filters)->count());
        $this->assertSame(1,app(DirectiveDashboard::class)->snapshot($one,null,$filters)['matching']);
        $date=Jalalian::fromCarbon(now())->format('Y/m/d');
        $this->assertSame(1,$report->list($one,['period'=>'custom','from'=>$date,'to'=>$date])->count());
        $this->actingAs($one)->get('/admin/management-secretariat-dashboard')->assertOk()->assertSee('SYNTH-VISIBLE-REPORT')->assertDontSee('SYNTH-PRIVATE-REPORT');
        $this->actingAs($one)->get(route('management-secretariat.report.pdf',$filters))->assertOk()->assertSee('SYNTH-VISIBLE-REPORT')->assertDontSee('SYNTH-PRIVATE-REPORT');
        $xlsx=$this->actingAs($one)->get(route('management-secretariat.report.excel',$filters))->assertOk();
        $this->assertStringStartsWith('PK',$xlsx->streamedContent());
    }
}
