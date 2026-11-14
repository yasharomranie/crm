<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('panel_appearance_settings') || Schema::hasColumn('panel_appearance_settings', 'modern_dashboard')) {
            return;
        }

        Schema::table('panel_appearance_settings', function (Blueprint $table) {
            $table->boolean('modern_dashboard')->default(true);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('panel_appearance_settings', 'modern_dashboard')) {
            Schema::table('panel_appearance_settings', function (Blueprint $table) {
                $table->dropColumn('modern_dashboard');
            });
        }
    }
};
