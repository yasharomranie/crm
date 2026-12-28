<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('secretariat_report_schedules',fn(Blueprint $table)=>$table->boolean('bale_enabled')->default(false));
        Schema::create('secretariat_bale_report_outbox',function(Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->unique()->constrained('secretariat_report_runs')->restrictOnDelete();
            $table->string('state',32)->default('pending');
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['state','id']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('secretariat_bale_report_outbox');
        Schema::table('secretariat_report_schedules',fn(Blueprint $table)=>$table->dropColumn('bale_enabled'));
    }
};
