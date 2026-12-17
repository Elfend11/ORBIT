<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lpj_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->restrictOnDelete();
            $table->string('original_filename', 255);
            $table->string('file_path', 255);
            $table->string('file_type', 20);
            $table->unsignedBigInteger('file_size');
            $table->enum('verification_status', ['uploaded', 'extracted', 'verified', 'rejected'])->default('uploaded');
            $table->foreignId('uploaded_by')->constrained('admins')->restrictOnDelete();
            $table->timestamps();

            $table->index('verification_status');
        });

        Schema::create('lpj_extractions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lpj_document_id')->unique()->constrained('lpj_documents')->cascadeOnDelete();
            $table->string('activity_title', 255)->nullable();
            $table->string('activity_date', 100)->nullable();
            $table->string('location', 255)->nullable();
            $table->string('responsible_person', 150)->nullable();
            $table->text('implementation_results')->nullable();
            $table->text('obstacles')->nullable();
            $table->text('solutions')->nullable();
            $table->text('evaluation_recommendations')->nullable();
            $table->json('raw_payload')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('lpj_committee_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lpj_extraction_id')->constrained('lpj_extractions')->cascadeOnDelete();
            $table->string('member_name', 150);
            $table->string('role_name', 100)->nullable();
            $table->timestamps();

            $table->index('lpj_extraction_id');
        });

        Schema::create('lpj_financial_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lpj_extraction_id')->constrained('lpj_extractions')->cascadeOnDelete();
            $table->enum('type', ['income', 'expense']);
            $table->string('description', 255);
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();

            $table->index('lpj_extraction_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lpj_financial_items');
        Schema::dropIfExists('lpj_committee_members');
        Schema::dropIfExists('lpj_extractions');
        Schema::dropIfExists('lpj_documents');
    }
};
