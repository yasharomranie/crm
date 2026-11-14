<?php

namespace App\Domain\System;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Makes sure the «برنامه‌نویس» role exists and that one given e-mail belongs
 * to a user holding it. Only a bcrypt hash is ever passed in (never a plain
 * password). An existing account keeps its own password; it only gains the role.
 */
class DeveloperAccountProvisioner
{
    public const ROLE = 'developer';

    /**
     * @return array{created: bool, role_assigned: bool}
     */
    public function provision(string $email, string $name, string $passwordHash): array
    {
        $result = ['created' => false, 'role_assigned' => false];

        if (! Schema::hasTable('users') || ! Schema::hasTable('roles') || ! Schema::hasTable('model_has_roles')) {
            return $result;
        }

        $role = Role::findOrCreate(self::ROLE, 'web');

        $userId = DB::table('users')->where('email', $email)->value('id');

        if ($userId === null) {
            $userId = DB::table('users')->insertGetId([
                'name' => $name,
                'email' => $email,
                'email_verified_at' => now(),
                'password' => $passwordHash,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $result['created'] = true;
        }

        $user = User::query()->find($userId);

        if ($user !== null && ! $user->hasRole(self::ROLE)) {
            $user->assignRole($role);
            $result['role_assigned'] = true;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $result;
    }
}
