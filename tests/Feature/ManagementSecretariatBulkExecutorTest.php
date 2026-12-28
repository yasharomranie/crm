<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\SecretariatSetup;
use App\Enums\SecretariatRole;
use App\Filament\Pages\ManagementSecretariatSetup;
use App\Models\Company;
use App\Models\Department;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ManagementSecretariatBulkExecutorTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_enrollment_is_scoped_atomic_idempotent_and_preserves_existing_roles(): void
    {
        $company=Company::factory()->create();
        $other=Company::factory()->create();
        $department=Department::factory()->create(['company_id'=>$company->id]);
        $foreignDepartment=Department::factory()->create(['company_id'=>$other->id]);
        $operator=User::factory()->create(['is_active'=>true,'department_id'=>$department->id]);
        $operator->assignRole(Role::findOrCreate('admin'));
        $role=Role::findOrCreate('staff-with-secretariat');
        $role->givePermissionTo(Permission::findOrCreate('management-secretariat-dashboard.access'));
        $make=function(array $attributes=[]) use ($department,$role) {
            $user=User::factory()->create(array_replace(['is_active'=>true,'department_id'=>$department->id],$attributes));
            $user->assignRole($role);
            return $user;
        };
        $first=$make(); $second=$make();
        $foreign=$make(['department_id'=>$foreignDepartment->id]); $inactive=$make(['is_active'=>false]);
        $chair=$make(); $disabled=$make();
        $noPermission=User::factory()->create(['is_active'=>true,'department_id'=>$department->id]);
        $setup=app(SecretariatSetup::class);
        $setup->setMembership($operator,$company->id,$chair->id,SecretariatRole::Chair,true);
        $setup->setMembership($operator,$company->id,$disabled->id,SecretariatRole::Executor,false);

        $this->assertEqualsCanonicalizing([$first->id,$second->id],$setup->executorCandidates($operator,$company->id)->pluck('id')->all());
        foreach([$foreign,$inactive,$noPermission] as $invalid) {
            try {
                $setup->enrollExecutors($operator,$company->id,[$first->id,$invalid->id]);
                $this->fail('Invalid staff must reject the entire selection.');
            } catch (ValidationException $e) { $this->assertArrayHasKey('executorTargets',$e->errors()); }
            $this->assertDatabaseMissing('secretariat_memberships',['company_id'=>$company->id,'user_id'=>$first->id]);
        }

        $this->actingAs($operator);
        Livewire::test(ManagementSecretariatSetup::class)->set('company',$company->id)
            ->call('selectAllExecutors')->assertSee('ثبت گروهی مسئولان اجرا')
            ->call('saveExecutors')->assertSet('executorTargets',[]);
        $this->assertDatabaseHas('secretariat_memberships',['company_id'=>$company->id,'user_id'=>$first->id,'role'=>'executor','is_active'=>true]);
        $this->assertDatabaseHas('secretariat_memberships',['company_id'=>$company->id,'user_id'=>$second->id,'role'=>'executor','is_active'=>true]);
        $this->assertSame(0,$setup->enrollExecutors($operator,$company->id,[$first->id,$chair->id,$disabled->id]));
        $this->assertSame(SecretariatRole::Chair,SecretariatMembership::where('user_id',$chair->id)->sole()->role);
        $this->assertFalse(SecretariatMembership::where('user_id',$disabled->id)->sole()->is_active);
        $this->assertDatabaseCount('secretariat_memberships',4);
        $this->assertDatabaseCount('secretariat_configuration_events',4);
        $this->assertCount(0,$setup->executorCandidates($operator,$company->id));
    }

    public function test_unassigned_staff_need_explicit_company_confirmation_and_foreign_members_are_excluded(): void
    {
        $company=Company::factory()->create();
        $other=Company::factory()->create();
        $operator=User::factory()->create(['is_active'=>true]);
        $operator->assignRole(Role::findOrCreate('admin'));
        $role=Role::findOrCreate('staff-with-secretariat');
        $role->givePermissionTo(Permission::findOrCreate('management-secretariat-dashboard.access'));
        $candidate=User::factory()->create(['is_active'=>true,'department_id'=>null]);
        $candidate->assignRole($role);
        $foreign=User::factory()->create(['is_active'=>true,'department_id'=>null]);
        $foreign->assignRole($role);
        $noPermission=User::factory()->create(['is_active'=>true,'department_id'=>null]);
        $setup=app(SecretariatSetup::class);
        $setup->setMembership($operator,$other->id,$foreign->id,SecretariatRole::Executor,true);
        $this->assertCount(0,$setup->executorCandidates($operator,$company->id));
        $this->assertSame([$candidate->id],$setup->executorCandidates($operator,$company->id,true)->pluck('id')->all());
        foreach([[$candidate->id,false],[$foreign->id,true],[$noPermission->id,true]] as [$id,$allow]) {
            try {
                $setup->enrollExecutors($operator,$company->id,[$id],$allow);
                $this->fail('Invalid membership must not be created.');
            } catch (ValidationException $e) { $this->assertArrayHasKey('executorTargets',$e->errors()); }
            $this->assertDatabaseMissing('secretariat_memberships',['company_id'=>$company->id,'user_id'=>$id]);
        }
        $this->actingAs($operator);
        Livewire::test(ManagementSecretariatSetup::class)->set('company',$company->id)
            ->assertSet('includeUnassigned',false)->set('includeUnassigned',true)
            ->call('selectAllExecutors')->assertSet('executorTargets',[(string)$candidate->id])
            ->set('company',$other->id)->assertSet('includeUnassigned',false)->assertSet('executorTargets',[])
            ->set('company',$company->id)->set('includeUnassigned',true)
            ->call('selectAllExecutors')->call('saveExecutors')->assertSet('executorTargets',[]);
        $this->assertDatabaseHas('secretariat_memberships',['company_id'=>$company->id,'user_id'=>$candidate->id,'role'=>'executor','is_active'=>true]);
        $this->assertNull($candidate->fresh()->department_id);
        $this->assertDatabaseMissing('secretariat_memberships',['company_id'=>$company->id,'user_id'=>$foreign->id]);
    }

}
