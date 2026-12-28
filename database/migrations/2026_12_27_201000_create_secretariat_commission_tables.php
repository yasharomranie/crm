<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secretariat_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            // One existing form is mapped once; no form field or value is rewritten.
            $table->foreignId('form_template_id')->unique()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('secretariat_commission_secretaries', function (Blueprint $table) {
            $table->foreignId('commission_id')->constrained('secretariat_commissions')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->primary(['commission_id', 'user_id'], 'secretariat_comm_sec_pk');
        });
        Schema::create('secretariat_agenda_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directive_id')->constrained('management_directives')->restrictOnDelete();
            $table->foreignId('commission_id')->constrained('secretariat_commissions')->restrictOnDelete();
            $table->foreignId('form_submission_id')->nullable()->constrained()->restrictOnDelete();
            // At most one active agenda entry per directive; finalized entries remain historical.
            $table->string('active_key', 40)->nullable()->unique();
            $table->string('state', 32)->default('queued');
            $table->string('decision', 32)->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('proposed_assignee')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('proposed_due_at')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
            $table->index(['commission_id', 'state'], 'secretariat_agenda_queue_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('secretariat_agenda_entries');
        Schema::dropIfExists('secretariat_commission_secretaries');
        Schema::dropIfExists('secretariat_commissions');
    }
};
