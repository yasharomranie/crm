<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * source_key names which part of its source a task came from - for a task
 * made from a «جدول وظیفه‌ساز» row, that row's id inside the form submission.
 * Existing tasks keep it empty. The unique index makes "one task per source
 * row" a database fact, so submitting or approving twice can never duplicate it
 * (rows with an empty key are exempt, as databases treat NULLs as distinct).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('source_key', 64)->nullable()->after('source_type');
            $table->unique(['source_type', 'source_id', 'source_key'], 'tasks_source_row_unique');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropUnique('tasks_source_row_unique');
            $table->dropColumn('source_key');
        });
    }
};
