<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('secretariat_ai_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->restrictOnDelete();
            $table->boolean('is_enabled')->default(false);
            $table->unsignedSmallInteger('daily_limit')->default(12);
            $table->timestamps();
        });
        Schema::create('secretariat_ai_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('focus',32);
            $table->string('status',32);
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->timestamps();
            $table->index(['company_id','user_id','created_at'],'secretariat_ai_daily');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('secretariat_ai_runs');
        Schema::dropIfExists('secretariat_ai_settings');
    }
};
