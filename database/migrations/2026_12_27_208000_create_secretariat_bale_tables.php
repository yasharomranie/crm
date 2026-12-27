<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('secretariat_bale_settings',function(Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->restrictOnDelete();
            $table->text('token')->nullable();
            $table->string('token_fingerprint',64)->nullable()->unique();
            $table->boolean('is_enabled')->default(false);
            $table->unsignedBigInteger('next_offset')->default(0);
            $table->string('last_result',32)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('secretariat_bale_links',function(Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('code_hash',64)->nullable()->unique();
            $table->timestamp('expires_at')->nullable();
            $table->string('chat_id',32)->nullable();
            $table->string('bale_user_id',32)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->boolean('reports_enabled')->default(false);
            $table->timestamps();
            $table->unique(['company_id','user_id']);
            $table->unique(['company_id','chat_id']);
            $table->unique(['company_id','bale_user_id'],'secretariat_bale_unique_user');
        });
        Schema::create('secretariat_bale_updates',function(Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('bot_fingerprint',64);
            $table->unsignedBigInteger('update_id');
            $table->string('state',32);
            $table->timestamps();
            $table->unique(['company_id','bot_fingerprint','update_id'],'sec_bale_replay_unique');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('secretariat_bale_updates');
        Schema::dropIfExists('secretariat_bale_links');
        Schema::dropIfExists('secretariat_bale_settings');
    }
};
