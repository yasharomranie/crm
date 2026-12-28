<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('secretariat_notification_settings',function(Blueprint $table) {
            $table->boolean('sms_enabled')->default(false);
            $table->unsignedSmallInteger('sms_daily_cap')->default(3);
        });
        Schema::create('secretariat_sms_preferences',function(Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('verified_phone_hash',64)->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('consented_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id','user_id']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('secretariat_sms_preferences');
        Schema::table('secretariat_notification_settings',fn(Blueprint $table)=>$table->dropColumn(['sms_enabled','sms_daily_cap']));
    }
};
