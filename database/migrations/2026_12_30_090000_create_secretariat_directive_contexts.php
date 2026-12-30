<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('secretariat_directive_contexts')) {
            return;
        }
        Schema::create('secretariat_directive_contexts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('directive_id')->constrained('management_directives')->cascadeOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
            $table->unique(['user_id','company_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('secretariat_directive_contexts');
    }
};
