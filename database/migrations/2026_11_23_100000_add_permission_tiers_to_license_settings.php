<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('license_settings') || Schema::hasColumn('license_settings', 'permission_tiers')) {
            return;
        }

        Schema::table('license_settings', function (Blueprint $table) {
            $table->json('permission_tiers')->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('license_settings', 'permission_tiers')) {
            Schema::table('license_settings', function (Blueprint $table) {
                $table->dropColumn('permission_tiers');
            });
        }
    }
};
