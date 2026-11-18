<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The holding's contractor registry ("پیمانکاران"). A contractor belongs to
 * one company, or to none (company_id null = shared by every company).
 * name_key is the normalised spelling of the name (Arabic/Persian letters
 * and digits unified, spaces removed) used only to catch duplicates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contractors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('legal_type')->default('legal');
            $table->string('name');
            $table->string('name_key')->index();
            $table->string('national_id')->nullable();
            $table->string('economic_code')->nullable();
            $table->string('registration_number')->nullable();
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('representative_name')->nullable();
            $table->string('representative_role')->nullable();
            $table->string('iban')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_verified')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['company_id', 'national_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contractors');
    }
};
