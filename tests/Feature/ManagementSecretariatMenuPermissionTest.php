<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\SecretariatSetup;
use App\Domain\ManagementSecretariat\DirectiveAccess;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ManagementSecretariatMenuPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_navigation_and_setup_permissions_do_not_grant_directive_authority(): void
    {
        $company=Company::factory()->create();
        $admin=User::factory()->create(['is_active'=>true]);
        $admin->assignRole(Role::findOrCreate('admin'));
        $viewer=User::factory()->create(['is_active'=>true]);
        $role=Role::findOrCreate('secretariat-viewer-test');
        $role->givePermissionTo(Permission::findOrCreate('management-secretariat-dashboard.access'));
        $viewer->assignRole($role);
        $outsider=User::factory()->create(['is_active'=>true]);
        $operator=User::factory()->create(['is_active'=>true]);
        $setupRole=Role::findOrCreate('secretariat-operator-test');
        $setupRole->givePermissionTo(Permission::findOrCreate('management-secretariat-setup.access'));
        $operator->assignRole($setupRole);

        $this->actingAs($admin)->get('/admin/management-secretariat-setup')->assertOk();
        $this->actingAs($admin)->get('/admin/management-secretariat-dashboard')->assertOk()->assertSee('مجوز ورود به ماژول دارید');
        $this->actingAs($viewer)->get('/admin/management-secretariat-dashboard')->assertOk()->assertSee('مجوز ورود به ماژول دارید');
        $this->get('/admin/management-secretariat-setup')->assertForbidden();
        $this->get('/admin/management-directive-create')->assertForbidden();
        $this->actingAs($outsider)->get('/admin/management-secretariat-setup')->assertForbidden();
        $this->get('/admin/management-secretariat-dashboard')->assertForbidden();
        $this->actingAs($operator)->get('/admin/management-secretariat-setup')->assertOk();

        $setup=app(SecretariatSetup::class);
        $setup->setMembership($admin,$company->id,$viewer->id,SecretariatRole::Executor,true);
        $this->assertSame(SecretariatRole::Executor,app(DirectiveAccess::class)->membership($viewer,$company->id)->role);
        $this->assertFalse(app(DirectiveAccess::class)->canIssue($viewer,$company->id));
        $this->assertFalse(app(DirectiveAccess::class)->canIssue($admin,$company->id));
        $this->actingAs($viewer)->get('/admin/management-secretariat-dashboard')->assertOk()->assertSee('دستورهای من')->assertDontSee('مرکز کنترل دستورات مدیریت')->assertDontSee('عملکرد واحدها')->assertDontSee('مجوز ورود به ماژول دارید');

        foreach ([$admin,$operator,$outsider] as $actor) {
            try {
                $setup->setMembership($actor,$company->id,$actor->id,SecretariatRole::Chair,true);
                $this->fail('Self-grant must remain forbidden.');
            } catch (HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        }
        $this->assertFalse(SecretariatSetup::canConfigure($viewer));
        $this->assertFalse(SecretariatSetup::canConfigure($outsider));
        $operator->forceFill(['is_active'=>false])->save();
        $this->assertFalse(SecretariatSetup::canConfigure($operator));
    }
}
