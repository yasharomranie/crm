<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('secretariat_report_proposals',function(Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('proposer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->text('payload');
            $table->string('state',16)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('schedule_id')->nullable()->constrained('secretariat_report_schedules')->restrictOnDelete();
            $table->timestamps();
            $table->index(['recipient_id','state','expires_at'],'sec_report_prop_inbox');
            $table->index(['proposer_id','company_id','state'],'sec_report_prop_sent');
        });
    }
    public function down(): void { Schema::dropIfExists('secretariat_report_proposals'); }
};
