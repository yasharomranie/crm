<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\DirectiveCreator;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ManagementSecretariatMobileNavigationTest extends TestCase
{
    use RefreshDatabase;

    private function nav(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        return new DOMXPath($dom);
    }

    public function test_all_six_management_pages_have_permission_aware_mobile_navigation(): void
    {
        $company=Company::factory()->create();
        $chair=User::factory()->create(['is_active'=>true]);
        $chair->assignRole(Role::findOrCreate('admin'));
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$chair->id,'role'=>SecretariatRole::Chair,'is_active'=>true]);
        $this->actingAs($chair);
        $pages=['dashboard'=>'management-secretariat-dashboard','create'=>'management-directive-create','assistant'=>'management-secretariat-assistant','reports'=>'management-secretariat-reports','setup'=>'management-secretariat-setup','training'=>'management-secretariat-training'];
        foreach($pages as $key=>$slug){
            $response=$this->get('/admin/'.$slug)->assertOk()->assertSeeHtml('data-secretariat-page="'.$key.'"');
            $xpath=$this->nav($response->getContent());
            $nav=$xpath->query('//nav[contains(@class,"sm-mobile-nav")]');
            $this->assertSame(1,$nav->length,$slug);
            $active=$xpath->query('//nav[contains(@class,"sm-mobile-nav")]//a[@aria-current="page"]');
            $this->assertSame(1,$active->length,$slug);
            $this->assertStringContainsString('/admin/'.$slug,$active->item(0)->getAttribute('href'));
            $this->assertSame(6,$xpath->query('//nav[contains(@class,"sm-mobile-nav")]//a')->length,$slug);
        }
    }

    public function test_worker_navigation_has_no_unauthorized_manager_pages_and_keeps_inbox(): void
    {
        $company=Company::factory()->create();
        $chair=User::factory()->create(['is_active'=>true]);
        $worker=User::factory()->create(['is_active'=>true]);
        foreach([[$chair,SecretariatRole::Chair],[$worker,SecretariatRole::Executor]] as [$user,$role]) SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$user->id,'role'=>$role,'is_active'=>true]);
        $role=Role::findOrCreate('mobile-worker');
        foreach(['management-secretariat-dashboard.access','management-secretariat-assistant.access','management-secretariat-training.access'] as $permission)$role->givePermissionTo(Permission::findOrCreate($permission));
        $worker->assignRole($role);
        app(DirectiveCreator::class)->create($chair,['company_id'=>$company->id,'assigned_to'=>$worker->id,'title'=>'دستور آزمایشی موبایل','description'=>'شرح','expected_result'=>'نتیجه','due_at'=>now()->addDay()->toDateTimeString(),'priority'=>'critical'],true);
        $response=$this->actingAs($worker)->get('/admin/management-secretariat-dashboard')->assertOk()->assertSee('دستور آزمایشی موبایل')->assertSeeHtml('sm-employee-filters');
        $xpath=$this->nav($response->getContent());
        $nav=$xpath->query('//nav[contains(@class,"sm-mobile-nav")]//a');
        $links=[];foreach($nav as $link)$links[]=$link->getAttribute('href');
        $this->assertCount(3,$links);
        foreach(['management-directive-create','management-secretariat-setup','management-secretariat-reports'] as $slug)$this->assertStringNotContainsString($slug,implode(' ',$links));
        $this->assertStringNotContainsString('مرکز کنترل دستورات مدیریت',$response->getContent());
    }
}
