<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('secretariat_bale_actions',function(Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('directive_id')->nullable()->constrained('management_directives')->restrictOnDelete();
            $table->string('bot_fingerprint',64);
            $table->string('code_hash',64)->unique();
            $table->string('kind',32);
            $table->text('payload')->nullable();
            $table->unsignedBigInteger('event_version')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('secretariat_bale_actions'); }
};
