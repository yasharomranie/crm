<?php

use App\Domain\System\DeveloperAccountProvisioner;
use Illuminate\Database\Migrations\Migration;

/**
 * Creates the «برنامه‌نویس» role and the owner's developer account.
 * The password is NOT stored here, only its bcrypt hash. Skipped under
 * automated tests so test databases stay empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        (new DeveloperAccountProvisioner)->provision(
            'yasharomranie26@gmail.com',
            'برنامه‌نویس',
            '$2y$12$1joEULV3yRShQE4xwY3LSObJMZ5wDVJM4bpfIGg936y.5JKu/NLtC',
        );
    }

    public function down(): void
    {
        //
    }
};
