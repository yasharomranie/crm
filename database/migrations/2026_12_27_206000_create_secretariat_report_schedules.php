<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('secretariat_report_schedules', function(Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('name',100);
            $table->string('focus',32)->default('all');
            $table->string('period',16)->default('all');
            $table->string('frequency',16)->default('daily');
            $table->unsignedSmallInteger('day_of_week')->default(6);
            $table->unsignedSmallInteger('jalali_day')->default(1);
            $table->string('time',5)->default('08:00');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $table->index(['user_id','company_id']);
        });
        Schema::create('secretariat_report_runs',function(Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('secretariat_report_schedules')->restrictOnDelete();
            $table->date('slot_date');
            $table->string('status',32);
            $table->json('metrics')->nullable();
            $table->string('scope_hash',64)->nullable();
            $table->timestamps();
            $table->unique(['schedule_id','slot_date'],'secretariat_report_unique_slot');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('secretariat_report_runs');
        Schema::dropIfExists('secretariat_report_schedules');
    }
};
