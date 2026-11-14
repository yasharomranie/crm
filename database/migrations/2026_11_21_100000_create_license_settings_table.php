<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('license_settings')) {
            return;
        }

        Schema::create('license_settings', function (Blueprint $table) {
            $table->id();
            $table->string('tier', 20)->default('gold');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_settings');
    }
};
