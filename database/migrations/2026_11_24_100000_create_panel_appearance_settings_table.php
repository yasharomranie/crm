<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('panel_appearance_settings')) {
            return;
        }

        Schema::create('panel_appearance_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('use_modern_theme')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('panel_appearance_settings');
    }
};
