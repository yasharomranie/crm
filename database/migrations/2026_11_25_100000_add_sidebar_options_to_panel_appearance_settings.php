<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('panel_appearance_settings')) {
            return;
        }

        Schema::table('panel_appearance_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('panel_appearance_settings', 'sidebar_collapsible')) {
                $table->boolean('sidebar_collapsible')->default(true);
            }

            if (! Schema::hasColumn('panel_appearance_settings', 'sidebar_accordion')) {
                $table->boolean('sidebar_accordion')->default(true);
            }
        });
    }

    public function down(): void
    {
        Schema::table('panel_appearance_settings', function (Blueprint $table) {
            $table->dropColumn(['sidebar_collapsible', 'sidebar_accordion']);
        });
    }
};
