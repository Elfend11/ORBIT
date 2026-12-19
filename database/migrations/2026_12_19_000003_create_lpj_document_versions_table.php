<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lpj_document_versions')) {
            Schema::create('lpj_document_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('lpj_document_id')->constrained('lpj_documents')->restrictOnDelete();
                $table->unsignedInteger('revision_number');
                $table->string('original_filename', 255);
                $table->string('file_path', 255);
                $table->string('file_type', 20);
                $table->unsignedBigInteger('file_size');
                $table->foreignId('uploaded_by')->constrained('admins')->restrictOnDelete();
                $table->text('revision_reason')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->unique(['lpj_document_id', 'revision_number'], 'lpj_doc_versions_doc_rev_unique');
            });
        }

        $expectedCount = DB::table('lpj_documents')
            ->whereNotNull('file_path')
            ->count();

        DB::table('lpj_documents')
            ->whereNotNull('file_path')
            ->orderBy('id')
            ->chunkById(100, function ($documents) {
                foreach ($documents as $doc) {
                    $revisionNumber = (int) ($doc->revision_number ?? 1);

                    $alreadyBackfilled = DB::table('lpj_document_versions')
                        ->where('lpj_document_id', $doc->id)
                        ->where('revision_number', $revisionNumber)
                        ->exists();

                    if ($alreadyBackfilled) {
                        continue;
                    }

                    DB::table('lpj_document_versions')->insert([
                        'lpj_document_id' => $doc->id,
                        'revision_number' => $revisionNumber,
                        'original_filename' => $doc->original_filename,
                        'file_path' => $doc->file_path,
                        'file_type' => $doc->file_type,
                        'file_size' => $doc->file_size,
                        'uploaded_by' => $doc->uploaded_by,
                        'revision_reason' => null,
                        'created_at' => $doc->created_at ?? now(),
                    ]);
                }
            });

        $actualCount = DB::table('lpj_document_versions')->count();
        $missingCount = DB::table('lpj_documents as d')
            ->leftJoin('lpj_document_versions as v', function ($join) {
                $join->on('v.lpj_document_id', '=', 'd.id')
                    ->on('v.revision_number', '=', DB::raw('COALESCE(d.revision_number, 1)'));
            })
            ->whereNotNull('d.file_path')
            ->whereNull('v.id')
            ->count();

        if ($actualCount !== $expectedCount || $missingCount !== 0) {
            throw new \RuntimeException(
                'Validasi backfill lpj_document_versions gagal: expected '
                . $expectedCount
                . ' baris versi, ditemukan '
                . $actualCount
                . ' baris, dan '
                . $missingCount
                . ' dokumen belum memiliki versi. Perbaiki data lalu jalankan ulang migration; tabel tidak di-drop otomatis.'
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('lpj_document_versions')) {
            return;
        }

        $versionCount = DB::table('lpj_document_versions')->count();
        if ($versionCount > 0) {
            throw new \RuntimeException(
                'Rollback migration 2026_12_19_000003 dibatalkan: tabel lpj_document_versions berisi '
                . $versionCount
                . ' riwayat versi file LPJ. Rollback akan menghapus riwayat tersebut; backup/ekspor data terlebih dahulu dan hapus baris secara manual hanya jika penghapusan riwayat memang disetujui.'
            );
        }

        Schema::dropIfExists('lpj_document_versions');
    }
};
