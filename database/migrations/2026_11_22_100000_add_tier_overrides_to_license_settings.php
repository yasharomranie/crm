<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('license_settings')) {
            return;
        }

        Schema::table('license_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('license_settings', 'module_tiers')) {
                $table->json('module_tiers')->nullable();
            }

            if (! Schema::hasColumn('license_settings', 'action_tiers')) {
                $table->json('action_tiers')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('license_settings', function (Blueprint $table) {
            $table->dropColumn(['module_tiers', 'action_tiers']);
        });
    }
};
