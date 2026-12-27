<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('secretariat_cancelled_drafts',function(Blueprint $table) {
            $table->id();
            $table->foreignId('form_submission_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('cancelled_by')->constrained('users')->restrictOnDelete();
            $table->string('reason',500);
            $table->timestamp('cancelled_at');
        });
    }
    public function down(): void { Schema::dropIfExists('secretariat_cancelled_drafts'); }
};
