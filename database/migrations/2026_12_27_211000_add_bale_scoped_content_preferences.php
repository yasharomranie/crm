<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('secretariat_bale_settings',function(Blueprint $table) {
            $table->boolean('directory_enabled')->default(false);
            $table->boolean('directive_details_enabled')->default(false);
        });
        Schema::table('secretariat_bale_links',fn(Blueprint $table)=>$table->boolean('details_consent')->default(false));
    }
    public function down(): void
    {
        Schema::table('secretariat_bale_links',fn(Blueprint $table)=>$table->dropColumn('details_consent'));
        Schema::table('secretariat_bale_settings',fn(Blueprint $table)=>$table->dropColumn(['directory_enabled','directive_details_enabled']));
    }
};
