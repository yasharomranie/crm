<?php

namespace Tests\Feature;

use App\Console\Commands\SyncAccessControlPermissions;
use App\Enums\ContractorType;
use App\Filament\Resources\Contractors\Pages\ManageContractors;
use App\Models\Company;
use App\Models\Contractor;
use App\Models\User;
use App\Support\IranianIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * "پیمانکاران" (phase 1 of the contractor-in-forms plan): the registry itself -
 * its data rules, duplicate protection, company scoping and permissions.
 */
class ContractorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('access-control:sync');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'admin']));

        return $user;
    }

    private function userWith(array $permissions): User
    {
        $role = Role::create(['name' => 'نقش پیمانکار '.fake()->unique()->numberBetween(1, 99999)]);
        $role->givePermissionTo(Permission::whereIn('name', $permissions)->get());

        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_the_module_is_registered_with_its_permissions_and_a_package_tier(): void
    {
        $this->assertTrue(Permission::where('name', 'contractors.view_any')->exists());
        $this->assertTrue(Permission::where('name', 'contractors.create')->exists());
        $this->assertArrayHasKey('contractors', SyncAccessControlPermissions::groupedDefinitions()['حقوقی و قرارداد']);
        $this->assertNotNull(config('license-packages.modules.contractors'));
    }

    public function test_the_list_page_is_denied_without_the_permission_and_open_with_it(): void
    {
        $this->actingAs($this->userWith(['documents.view_any']))
            ->get('/admin/contractors')
            ->assertForbidden();

        $this->actingAs($this->userWith(['contractors.view_any']))
            ->get('/admin/contractors')
            ->assertSuccessful();
    }

    public function test_the_list_shows_contractors(): void
    {
        $contractor = Contractor::factory()->create();

        Livewire::actingAs($this->admin())
            ->test(ManageContractors::class)
            ->assertCanSeeTableRecords([$contractor]);
    }

    public function test_a_contractor_can_be_created_and_remembers_who_created_it(): void
    {
        $admin = $this->admin();
        $company = Company::factory()->create();

        Livewire::actingAs($admin)
            ->test(ManageContractors::class)
            ->mountAction('create')
            ->setActionData([
                'company_id' => $company->id,
                'legal_type' => ContractorType::Legal->value,
                'name' => 'شرکت راهسازان',
                'national_id' => '۱۰۱۰۱۰۱۰۱۰۱',
                'is_active' => true,
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $contractor = Contractor::sole();

        $this->assertSame($company->id, $contractor->company_id);
        $this->assertSame('10101010101', $contractor->national_id);
        $this->assertSame($admin->id, $contractor->created_by);
        $this->assertTrue($contractor->is_verified);
    }

    public function test_a_contractor_without_a_company_is_shared(): void
    {
        Livewire::actingAs($this->admin())
            ->test(ManageContractors::class)
            ->mountAction('create')
            ->setActionData(['legal_type' => 'legal', 'name' => 'پیمانکار مشترک', 'is_active' => true])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertNull(Contractor::sole()->company_id);
    }

    public function test_the_same_name_in_another_spelling_is_a_duplicate_within_a_company_but_not_across_companies(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        Contractor::factory()->create(['company_id' => $company->id, 'name' => 'شرکت كیان ۱']);

        // Arabic ک and a different space/digit spelling: still the same name.
        Livewire::actingAs($this->admin())
            ->test(ManageContractors::class)
            ->mountAction('create')
            ->setActionData(['company_id' => $company->id, 'legal_type' => 'legal', 'name' => 'شرکت کیان1', 'is_active' => true])
            ->callMountedAction()
            ->assertHasActionErrors(['name']);

        $this->assertSame(1, Contractor::count());

        Livewire::actingAs($this->admin())
            ->test(ManageContractors::class)
            ->mountAction('create')
            ->setActionData(['company_id' => $other->id, 'legal_type' => 'legal', 'name' => 'شرکت کیان 1', 'is_active' => true])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(2, Contractor::count());
    }

    public function test_an_individuals_national_code_needs_a_valid_check_digit(): void
    {
        Livewire::actingAs($this->admin())
            ->test(ManageContractors::class)
            ->mountAction('create')
            ->setActionData(['legal_type' => 'individual', 'name' => 'آقای نمونه', 'national_id' => '0499370899', 'is_active' => true])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        Livewire::actingAs($this->admin())
            ->test(ManageContractors::class)
            ->mountAction('create')
            ->setActionData(['legal_type' => 'individual', 'name' => 'آقای دیگر', 'national_id' => '0499370898', 'is_active' => true])
            ->callMountedAction()
            ->assertHasActionErrors(['national_id']);
    }

    public function test_a_companys_national_id_must_be_eleven_digits(): void
    {
        Livewire::actingAs($this->admin())
            ->test(ManageContractors::class)
            ->mountAction('create')
            ->setActionData(['legal_type' => 'legal', 'name' => 'شرکت کوتاه', 'national_id' => '12345', 'is_active' => true])
            ->callMountedAction()
            ->assertHasActionErrors(['national_id']);
    }

    public function test_editing_a_contractor_does_not_trip_its_own_duplicate_check(): void
    {
        $contractor = Contractor::factory()->create(['name' => 'پیمانکار ویرایشی']);

        Livewire::actingAs($this->admin())
            ->test(ManageContractors::class)
            ->mountTableAction('edit', $contractor)
            ->setTableActionData(['name' => 'پیمانکار ویرایشی', 'legal_type' => 'legal', 'phone' => '02112345678'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame('02112345678', $contractor->fresh()->phone);
    }

    public function test_deleting_a_contractor_keeps_the_row_for_anything_that_refers_to_it(): void
    {
        $contractor = Contractor::factory()->create();

        Livewire::actingAs($this->admin())
            ->test(ManageContractors::class)
            ->callTableAction('delete', $contractor);

        $this->assertSoftDeleted($contractor);
    }

    public function test_available_to_a_company_means_its_own_plus_the_shared_ones(): void
    {
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $own = Contractor::factory()->create(['company_id' => $company->id]);
        $shared = Contractor::factory()->create(['company_id' => null]);
        $foreign = Contractor::factory()->create(['company_id' => $other->id]);

        $ids = Contractor::query()->availableTo($company->id)->pluck('id')->all();

        $this->assertContains($own->id, $ids);
        $this->assertContains($shared->id, $ids);
        $this->assertNotContains($foreign->id, $ids);
        $this->assertCount(3, Contractor::query()->availableTo(null)->get());
    }

    public function test_the_snapshot_carries_the_identifying_details(): void
    {
        $contractor = Contractor::factory()->create([
            'name' => 'شرکت نمونه', 'legal_type' => ContractorType::Legal, 'national_id' => '12345678901',
            'representative_name' => 'علی رضایی', 'representative_role' => 'مدیرعامل',
        ]);

        $snapshot = $contractor->snapshot();

        $this->assertSame('شرکت نمونه', $snapshot['name']);
        $this->assertSame('12345678901', $snapshot['national_id']);
        $this->assertSame('علی رضایی', $snapshot['representative_name']);
        $this->assertSame('حقوقی (شرکت)', $snapshot['legal_type']);
    }

    public function test_identifiers_are_normalised_and_checked(): void
    {
        $this->assertSame('12345', IranianIdentity::digits('۱۲ ۳٤۵'));
        $this->assertNull(IranianIdentity::digits('—'));
        $this->assertSame(IranianIdentity::nameKey('شرکت كيان ۱'), IranianIdentity::nameKey('شرکت‌کیان1'));

        $this->assertTrue(IranianIdentity::isValidNationalCode('0499370899'));
        $this->assertTrue(IranianIdentity::isValidNationalCode('۰۴۹۹۳۷۰۸۹۹'));
        $this->assertFalse(IranianIdentity::isValidNationalCode('0499370898'));
        $this->assertFalse(IranianIdentity::isValidNationalCode('1111111111'));
        $this->assertFalse(IranianIdentity::isValidNationalCode('123'));

        $this->assertTrue(IranianIdentity::isValidLegalNationalId('10101010101'));
        $this->assertFalse(IranianIdentity::isValidLegalNationalId('1010101010'));

        $this->assertTrue(IranianIdentity::isValidIban('IR062960000000100324200001'));
        $this->assertTrue(IranianIdentity::isValidIban('ir06 2960 0000 0010 0324 2000 01'));
        $this->assertFalse(IranianIdentity::isValidIban('IR062960000000100324200002'));
        $this->assertFalse(IranianIdentity::isValidIban('GB82WEST12345698765432'));
    }
}
