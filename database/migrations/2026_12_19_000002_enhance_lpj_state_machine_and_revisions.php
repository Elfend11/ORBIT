<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lpj_documents', function (Blueprint $table) {
            $table->foreignId('parent_document_id')
                ->nullable()
                ->after('activity_id')
                ->constrained('lpj_documents')
                ->nullOnDelete();
            $table->unsignedInteger('revision_number')->default(1)->after('parent_document_id');
            $table->unique(['parent_document_id', 'revision_number'], 'lpj_documents_parent_revision_unique');
            $table->enum('verification_status', ['uploaded', 'extracted', 'reviewed', 'verified', 'rejected'])
                ->default('uploaded')
                ->change();
            $table->text('rejection_reason')->nullable()->after('verification_status');
            $table->timestamp('rejected_at')->nullable()->after('rejection_reason');
            $table->foreignId('rejected_by')->nullable()->after('rejected_at')->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('rejected_by');
            $table->foreignId('reviewed_by')->nullable()->after('reviewed_at')->constrained('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        $reviewedCount = DB::table('lpj_documents')
            ->where('verification_status', 'reviewed')
            ->count();

        if ($reviewedCount > 0) {
            throw new \RuntimeException(
                'Rollback migration 2026_12_19_000002 dibatalkan: masih ada '
                . $reviewedCount
                . ' dokumen LPJ berstatus reviewed. Selesaikan atau arsipkan data tersebut secara manual sebelum rollback agar tidak terjadi kehilangan data.'
            );
        }

        $revisionCount = DB::table('lpj_documents')
            ->whereNotNull('parent_document_id')
            ->count();

        if ($revisionCount > 0) {
            throw new \RuntimeException(
                'Rollback migration 2026_12_19_000002 dibatalkan: masih ada '
                . $revisionCount
                . ' dokumen revisi LPJ yang terhubung ke parent_document_id. Ekspor atau selesaikan relasi revisi secara manual sebelum rollback.'
            );
        }

        Schema::table('lpj_documents', function (Blueprint $table) {
            $table->dropUnique('lpj_documents_parent_revision_unique');
            $table->dropForeign(['parent_document_id']);
            $table->dropForeign(['rejected_by']);
            $table->dropForeign(['reviewed_by']);
            $table->dropColumn([
                'parent_document_id',
                'revision_number',
                'rejection_reason',
                'rejected_at',
                'rejected_by',
                'reviewed_at',
                'reviewed_by',
            ]);
            $table->enum('verification_status', ['uploaded', 'extracted', 'verified', 'rejected'])
                ->default('uploaded')
                ->change();
        });
    }
};
