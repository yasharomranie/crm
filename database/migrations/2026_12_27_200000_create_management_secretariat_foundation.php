<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secretariat_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('role', 32);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'user_id']);
        });
        Schema::create('management_directives', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('supervisor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('task_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('issuer_role', 32);
            $table->string('title');
            $table->text('description');
            $table->text('expected_result');
            $table->string('priority', 32)->default('normal');
            $table->string('status', 32)->default('draft');
            $table->boolean('confidential')->default(false);
            $table->unsignedTinyInteger('progress')->default(0);
            $table->timestamp('due_at')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status', 'due_at'], 'management_directives_due_idx');
            $table->index(['assigned_to', 'status'], 'management_directives_assignee_idx');
        });
        Schema::create('management_directive_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directive_id')->constrained('management_directives')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('event_type', 40);
            $table->text('note')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->index(['directive_id', 'occurred_at'], 'management_directive_events_time_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('management_directive_events');
        Schema::dropIfExists('management_directives');
        Schema::dropIfExists('secretariat_memberships');
    }
};
