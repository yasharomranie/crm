<?php

namespace Tests\Feature;

use App\Domain\System\DeveloperAccountProvisioner;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DeveloperAccountTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'dev@example.test';

    public function test_provisioning_creates_the_role_and_a_user_with_the_given_hash(): void
    {
        $hash = Hash::make('a-long-random-password');

        $result = (new DeveloperAccountProvisioner)->provision(self::EMAIL, 'برنامه‌نویس', $hash);

        $this->assertTrue($result['created']);
        $this->assertTrue($result['role_assigned']);

        $user = User::where('email', self::EMAIL)->firstOrFail();
        $this->assertTrue($user->isDeveloper());
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('a-long-random-password', $user->password));
        $this->assertDatabaseHas('roles', ['name' => 'developer']);
    }

    public function test_provisioning_is_idempotent(): void
    {
        $provisioner = new DeveloperAccountProvisioner;
        $provisioner->provision(self::EMAIL, 'برنامه‌نویس', Hash::make('x-password-1'));
        $second = $provisioner->provision(self::EMAIL, 'برنامه‌نویس', Hash::make('x-password-2'));

        $this->assertFalse($second['created']);
        $this->assertFalse($second['role_assigned']);
        $this->assertSame(1, User::where('email', self::EMAIL)->count());
        $this->assertTrue(Hash::check('x-password-1', User::where('email', self::EMAIL)->value('password')));
    }

    public function test_an_existing_account_keeps_its_password_and_only_gains_the_role(): void
    {
        $existing = User::factory()->create(['email' => self::EMAIL, 'password' => 'old-password-123']);

        $result = (new DeveloperAccountProvisioner)->provision(self::EMAIL, 'برنامه‌نویس', Hash::make('new-password-456'));

        $this->assertFalse($result['created']);
        $this->assertTrue($result['role_assigned']);
        $this->assertTrue($existing->fresh()->isDeveloper());
        $this->assertTrue(Hash::check('old-password-123', $existing->fresh()->password));
    }

    public function test_a_developer_passes_every_permission_check(): void
    {
        $developer = User::factory()->create();
        $developer->assignRole(Role::findOrCreate('developer', 'web'));

        $this->assertTrue($developer->hasRole('admin'));
        $this->assertTrue(Gate::forUser($developer)->allows('viewAny', Department::class));
    }

    public function test_an_admin_is_not_a_developer(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));

        $this->assertTrue($admin->hasRole('admin'));
        $this->assertFalse($admin->isDeveloper());
    }

    public function test_developer_role_and_accounts_are_hidden_from_non_developers(): void
    {
        $developer = User::factory()->create();
        $developer->assignRole(Role::findOrCreate('developer', 'web'));
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));

        $this->actingAs($admin);
        $this->assertFalse(UserResource::getEloquentQuery()->whereKey($developer->id)->exists());
        $this->assertFalse(RoleResource::getEloquentQuery()->where('name', 'developer')->exists());

        $this->actingAs($developer);
        $this->assertTrue(UserResource::getEloquentQuery()->whereKey($developer->id)->exists());
        $this->assertTrue(RoleResource::getEloquentQuery()->where('name', 'developer')->exists());
    }

    public function test_the_migration_is_a_no_op_under_automated_tests(): void
    {
        $this->assertSame(0, User::count());
        $this->assertDatabaseMissing('roles', ['name' => 'developer']);
    }
}
