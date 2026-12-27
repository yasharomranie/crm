<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('secretariat_report_schedules',function(Blueprint $table) {
            $table->boolean('include_ai')->default(false);
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->restrictOnDelete();
        });
        Schema::create('secretariat_report_analysis',function(Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->unique()->constrained('secretariat_report_runs')->restrictOnDelete();
            $table->string('state',32)->default('pending');
            $table->string('scope_role',32)->nullable();
            $table->text('suggestion')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['state','id']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('secretariat_report_analysis');
        Schema::table('secretariat_report_schedules',function(Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('assignee_id');
            $table->dropColumn('include_ai');
        });
    }
};
