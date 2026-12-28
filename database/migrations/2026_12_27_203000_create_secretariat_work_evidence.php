<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('management_directive_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directive_id')->constrained('management_directives')->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('title');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('result_note')->nullable();
            $table->timestamps();
            $table->index(['assigned_to','completed_at'], 'management_items_assignee');
        });
        Schema::create('management_directive_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('directive_id')->constrained('management_directives')->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('file_path')->unique();
            $table->string('original_name');
            $table->string('sha256',64);
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('management_directive_attachments');
        Schema::dropIfExists('management_directive_items');
    }
};
