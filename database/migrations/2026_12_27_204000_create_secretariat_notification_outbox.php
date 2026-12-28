<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('secretariat_notification_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->restrictOnDelete();
            // Always off until the organization explicitly enables its channels.
            $table->boolean('is_enabled')->default(false);
            $table->boolean('database_enabled')->default(true);
            $table->boolean('push_enabled')->default(false);
            $table->string('quiet_starts_at',5)->default('18:00');
            $table->string('quiet_ends_at',5)->default('08:00');
            $table->json('working_days')->nullable();
            $table->unsignedSmallInteger('escalation_hours')->default(24);
            $table->timestamps();
        });
        Schema::create('secretariat_notification_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directive_id')->constrained('management_directives')->restrictOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->string('channel',20);
            $table->string('kind',32);
            $table->string('window_key',80);
            $table->string('fingerprint',64)->unique();
            $table->string('state',20)->default('pending');
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('result_code',40)->nullable();
            $table->timestamps();
            $table->index(['state','id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('secretariat_notification_outbox');
        Schema::dropIfExists('secretariat_notification_settings');
    }
};
