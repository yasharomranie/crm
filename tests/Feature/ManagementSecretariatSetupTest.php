<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\SecretariatSetup;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\FormTemplate;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ManagementSecretariatSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_developer_can_provision_another_user_but_not_self_and_admin_has_no_implicit_authority(): void
    {
        $company=Company::factory()->create();
        $developer=User::factory()->create(['is_active'=>true]);
        $developer->assignRole(Role::findOrCreate('developer'));
        $admin=User::factory()->create(['is_active'=>true]);
        $admin->assignRole(Role::findOrCreate('admin'));
        $target=User::factory()->create(['is_active'=>true]);
        $service=app(SecretariatSetup::class);
        $service->setMembership($developer,$company->id,$target->id,SecretariatRole::CommissionSecretary,true);
        $this->assertSame(SecretariatRole::CommissionSecretary,SecretariatMembership::sole()->role);
        $template=FormTemplate::factory()->create(['department_id'=>null,'is_active'=>true]);
        $commission=$service->mapCommission($developer,$company->id,$template->id,'کمیسیون مصنوعی');
        $service->setSecretary($developer,$commission->id,$target->id,true);
        $this->assertTrue($commission->secretaries()->whereKey($target->id)->exists());
        foreach ([$developer,$admin] as $actor) {
            try {
                $service->setMembership($actor,$company->id,$actor->id,SecretariatRole::Chair,true);
                $this->fail('Implicit privilege escalation blocked.');
            } catch (HttpException $e) { $this->assertSame(403,$e->getStatusCode()); }
        }
        $this->assertSame(1,SecretariatMembership::count());
        $this->assertDatabaseCount('secretariat_configuration_events',3);
    }
}
