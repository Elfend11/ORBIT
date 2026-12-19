<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\LpjDocument;
use App\Models\LpjDocumentVersion;
use App\Models\LpjExtraction;
use App\Models\Role;
use App\Models\WorkProgram;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class LpjStateMachineTest extends TestCase
{
    use RefreshDatabase;

    private Admin $sekretaris;
    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $role = Role::create([
            'name' => 'sekretaris',
            'display_name' => 'Sekretaris',
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => $role->id,
            'name' => 'Sekretaris LPJ',
            'email' => 'sekretaris-lpj@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $program = WorkProgram::create([
            'title' => 'Proker LPJ',
            'period_year' => 2026,
            'status' => 'ongoing',
            'created_by' => $this->sekretaris->id,
        ]);

        $this->activity = Activity::create([
            'work_program_id' => $program->id,
            'title' => 'Kegiatan LPJ',
            'activity_date' => '2026-05-10',
            'location' => 'Aula',
            'status' => 'completed',
            'created_by' => $this->sekretaris->id,
        ]);
    }

    private function makeValidDocx(string $name = 'lpj.docx'): UploadedFile
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'lpj_');
        $zip = new ZipArchive();
        $zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:body><w:p><w:r><w:t>Judul Kegiatan: Kegiatan LPJ</w:t></w:r></w:p></w:body>'
            . '</w:document>';
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();

        return new UploadedFile($tempPath, $name, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }

    public function test_full_valid_state_machine_and_immutability_of_verified_lpj(): void
    {
        $this->actingAs($this->sekretaris);

        // 1. Upload LPJ baru
        $uploadRes = $this->postJson('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $this->makeValidDocx(),
        ])->assertCreated();

        $docId = $uploadRes->json('data.id');
        $this->assertDatabaseHas('lpj_documents', ['id' => $docId, 'verification_status' => 'uploaded']);

        // 9. Percobaan verifikasi sebelum ekstraksi/review ditolak
        $this->postJson("/internal/lpj-documents/{$docId}/verify")->assertUnprocessable();

        // 2. Ekstraksi berhasil
        $this->postJson("/internal/lpj-documents/{$docId}/extract")->assertOk();
        $this->assertDatabaseHas('lpj_documents', ['id' => $docId, 'verification_status' => 'extracted']);

        // Percobaan verifikasi langsung dari extracted (tanpa review) ditolak
        $this->postJson("/internal/lpj-documents/{$docId}/verify")->assertUnprocessable();

        // 4. Review hasil ekstraksi
        $this->putJson("/internal/lpj-documents/{$docId}/extraction", [
            'activity_title' => 'Kegiatan LPJ Terverifikasi',
        ])->assertOk();
        $this->assertDatabaseHas('lpj_documents', ['id' => $docId, 'verification_status' => 'reviewed']);

        // 5. Verifikasi LPJ valid
        $this->postJson("/internal/lpj-documents/{$docId}/verify")->assertOk();
        $this->assertDatabaseHas('lpj_documents', ['id' => $docId, 'verification_status' => 'verified']);

        // 10 & 11. Percobaan verifikasi ulang & mengubah LPJ verified ditolak
        $this->postJson("/internal/lpj-documents/{$docId}/verify")->assertUnprocessable();
        $this->postJson("/internal/lpj-documents/{$docId}/extract")->assertUnprocessable();
        $this->putJson("/internal/lpj-documents/{$docId}/extraction", ['activity_title' => 'Ubah'])->assertUnprocessable();
        $this->postJson("/internal/lpj-documents/{$docId}/reject", ['reason' => 'Coba tolak'])->assertUnprocessable();
        $this->postJson("/internal/lpj-documents/{$docId}/reupload", ['document' => $this->makeValidDocx()])->assertUnprocessable();

        // 12, 13, 14. Koreksi pasca-verifikasi menggunakan entitas revisi baru
        $reviseRes = $this->postJson("/internal/lpj-documents/{$docId}/revise", [
            'document' => $this->makeValidDocx('lpj-revisi.docx'),
        ])->assertCreated();

        $revisionId = $reviseRes->json('data.id');
        $this->assertNotEquals($docId, $revisionId);
        $this->assertDatabaseHas('lpj_documents', ['id' => $docId, 'verification_status' => 'verified']);
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $revisionId,
            'parent_document_id' => $docId,
            'revision_number' => 2,
            'verification_status' => 'uploaded',
        ]);

        $original = LpjDocument::with('revisions')->findOrFail($docId);
        $this->assertCount(1, $original->revisions);
        $this->assertEquals($revisionId, $original->revisions->first()->id);

        $this->assertDatabaseHas('lpj_document_versions', [
            'lpj_document_id' => $docId,
            'revision_number' => 1,
        ]);
        $this->assertDatabaseHas('lpj_document_versions', [
            'lpj_document_id' => $revisionId,
            'revision_number' => 2,
        ]);
    }

    public function test_rejection_reupload_and_extraction_failure_preserve_original_file(): void
    {
        $this->actingAs($this->sekretaris);

        // 3. Ekstraksi gagal tetap mempertahankan file asli
        $corruptFile = UploadedFile::fake()->create('corrupt.pdf', 10, 'application/pdf');
        $failDocId = $this->postJson('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $corruptFile,
        ])->assertCreated()->json('data.id');

        $failDoc = LpjDocument::findOrFail($failDocId);
        $this->postJson("/internal/lpj-documents/{$failDocId}/extract")->assertUnprocessable();
        Storage::disk('local')->assertExists($failDoc->file_path);
        $this->assertDatabaseHas('lpj_documents', ['id' => $failDocId, 'verification_status' => 'rejected']);

        // 6 & 7. Penolakan LPJ dan reupload pada pengajuan yang sama
        $docId = $this->postJson('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $this->makeValidDocx(),
        ])->assertCreated()->json('data.id');

        $this->postJson("/internal/lpj-documents/{$docId}/reject", [
            'reason' => 'Lampiran kurang lengkap',
        ])->assertOk();

        $this->assertDatabaseHas('lpj_documents', [
            'id' => $docId,
            'verification_status' => 'rejected',
            'rejection_reason' => 'Lampiran kurang lengkap',
        ]);

        $this->postJson("/internal/lpj-documents/{$docId}/reupload", [
            'document' => $this->makeValidDocx('lpj-perbaikan.docx'),
        ])->assertOk();

        $this->assertDatabaseHas('lpj_documents', [
            'id' => $docId,
            'verification_status' => 'uploaded',
            'rejection_reason' => null,
            'revision_number' => 2,
        ]);

        $versions = LpjDocumentVersion::where('lpj_document_id', $docId)
            ->orderBy('revision_number')
            ->get();

        $this->assertCount(2, $versions);
        $this->assertEquals(1, $versions[0]->revision_number);
        $this->assertEquals(2, $versions[1]->revision_number);
        $this->assertEquals('Lampiran kurang lengkap', $versions[1]->revision_reason);
        Storage::disk('local')->assertExists($versions[0]->file_path);
        Storage::disk('local')->assertExists($versions[1]->file_path);

        $this->expectException(\RuntimeException::class);
        $versions[0]->update(['original_filename' => 'tampered.docx']);
    }

    private function uploadDocx(string $name = 'lpj.docx')
    {
        return $this->postJson('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $this->makeValidDocx($name),
        ]);
    }

    private function uploadAndReviewWithChildren(): int
    {
        $docId = $this->uploadDocx()->assertCreated()->json('data.id');

        $this->postJson("/internal/lpj-documents/{$docId}/extract")->assertOk();
        $this->putJson("/internal/lpj-documents/{$docId}/extraction", [
            'activity_title' => 'Kegiatan Dengan Anak Ekstraksi',
            'committee_members' => [
                ['member_name' => 'Siti Aminah', 'role_name' => 'Sekretaris'],
                ['member_name' => 'Andi Wijaya', 'role_name' => 'Bendahara'],
            ],
            'financial_items' => [
                ['type' => 'income', 'description' => 'Dana sponsor', 'amount' => 1500000],
                ['type' => 'expense', 'description' => 'Konsumsi', 'amount' => 500000],
            ],
        ])->assertOk();

        $this->assertDatabaseCount('lpj_committee_members', 2);
        $this->assertDatabaseCount('lpj_financial_items', 2);

        return $docId;
    }

    public function test_reupload_clears_old_extraction_children_and_keeps_version_history_and_files(): void
    {
        $this->actingAs($this->sekretaris);

        $docId = $this->uploadAndReviewWithChildren();
        $oldDocument = LpjDocument::with('extraction')->findOrFail($docId);
        $oldVersion = LpjDocumentVersion::where('lpj_document_id', $docId)->where('revision_number', 1)->firstOrFail();

        $this->postJson("/internal/lpj-documents/{$docId}/reject", [
            'reason' => 'Lampiran kurang lengkap',
        ])->assertOk();

        $this->postJson("/internal/lpj-documents/{$docId}/reupload", [
            'document' => $this->makeValidDocx('lpj-perbaikan-2.docx'),
        ])->assertOk()
            ->assertJsonPath('data.verification_status', 'uploaded')
            ->assertJsonPath('data.revision_number', 2)
            ->assertJsonPath('data.rejection_reason', null);

        $this->assertDatabaseCount('lpj_extractions', 0);
        $this->assertDatabaseCount('lpj_committee_members', 0);
        $this->assertDatabaseCount('lpj_financial_items', 0);

        $updated = LpjDocument::findOrFail($docId);
        $this->assertSame('uploaded', $updated->verification_status);
        $this->assertNull($updated->rejection_reason);
        $this->assertNull($updated->rejected_at);
        $this->assertNull($updated->rejected_by);
        $this->assertNull($updated->reviewed_at);
        $this->assertNull($updated->reviewed_by);
        $this->assertSame(2, $updated->revision_number);
        $this->assertNotSame($oldDocument->file_path, $updated->file_path);

        Storage::disk('local')->assertExists($oldVersion->file_path);
        Storage::disk('local')->assertExists($updated->file_path);

        $versions = LpjDocumentVersion::where('lpj_document_id', $docId)
            ->orderBy('revision_number')
            ->get();
        $this->assertCount(2, $versions);
        $this->assertSame('lpj-perbaikan-2.docx', $versions[1]->original_filename);
        $this->assertSame('Lampiran kurang lengkap', $versions[1]->revision_reason);

        $audit = AuditLog::where('module', 'lpj_documents')
            ->where('target_id', $docId)
            ->where('action', 'reupload')
            ->firstOrFail();
        $this->assertSame('rejected', $audit->old_values['verification_status']);
        $this->assertNotNull($audit->old_values['extraction']);
        $this->assertSame('uploaded', $audit->new_values['verification_status']);
        $this->assertNull($audit->new_values['extraction']);
    }

    public function test_reupload_followed_by_extraction_failure_leaves_only_error_extraction_and_versions(): void
    {
        $this->actingAs($this->sekretaris);

        $docId = $this->uploadAndReviewWithChildren();
        $this->postJson("/internal/lpj-documents/{$docId}/reject", [
            'reason' => 'Format tidak terbaca',
        ])->assertOk();

        $this->postJson("/internal/lpj-documents/{$docId}/reupload", [
            'document' => UploadedFile::fake()->createWithContent('rusak.docx', 'bukan zip docx'),
        ])->assertOk()
            ->assertJsonPath('data.verification_status', 'uploaded')
            ->assertJsonPath('data.revision_number', 2);

        $this->postJson("/internal/lpj-documents/{$docId}/extract")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Ekstraksi LPJ gagal.');

        $this->assertDatabaseHas('lpj_documents', [
            'id' => $docId,
            'verification_status' => 'rejected',
            'revision_number' => 2,
            'reviewed_at' => null,
            'reviewed_by' => null,
        ]);
        $this->assertDatabaseCount('lpj_extractions', 1);
        $this->assertDatabaseCount('lpj_committee_members', 0);
        $this->assertDatabaseCount('lpj_financial_items', 0);

        $extraction = LpjExtraction::where('lpj_document_id', $docId)->firstOrFail();
        $this->assertArrayHasKey('error', $extraction->raw_payload ?? []);
        $this->assertNull($extraction->activity_title);

        $versions = LpjDocumentVersion::where('lpj_document_id', $docId)->orderBy('revision_number')->get();
        $this->assertCount(2, $versions);
        foreach ($versions as $version) {
            Storage::disk('local')->assertExists($version->file_path);
        }

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'extract_failed',
            'module' => 'lpj_documents',
            'target_id' => $docId,
        ]);
    }

    public function test_extraction_failure_clears_previous_extraction_children_and_keeps_original_file(): void
    {
        $this->actingAs($this->sekretaris);

        $docId = $this->uploadAndReviewWithChildren();
        $document = LpjDocument::findOrFail($docId);
        $this->assertSame('reviewed', $document->verification_status);

        // Return to extracted state while keeping old extraction children, then corrupt file content.
        $document->update(['verification_status' => 'extracted']);
        Storage::disk('local')->put($document->file_path, 'bukan zip docx lagi');

        $this->postJson("/internal/lpj-documents/{$docId}/extract")->assertStatus(422);

        $this->assertDatabaseHas('lpj_documents', [
            'id' => $docId,
            'verification_status' => 'rejected',
        ]);
        $this->assertDatabaseCount('lpj_extractions', 1);
        $this->assertDatabaseCount('lpj_committee_members', 0);
        $this->assertDatabaseCount('lpj_financial_items', 0);

        $extraction = LpjExtraction::where('lpj_document_id', $docId)->firstOrFail();
        $this->assertArrayHasKey('error', $extraction->raw_payload ?? []);
        $this->assertNull($extraction->verified_by);

        Storage::disk('local')->assertExists($document->file_path);
        $this->assertDatabaseCount('lpj_document_versions', 1);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'extract_failed',
            'module' => 'lpj_documents',
            'target_id' => $docId,
        ]);
    }

    public function test_duplicate_revision_is_rejected_without_orphan_file_and_unique_constraint_enforced(): void
    {
        $this->actingAs($this->sekretaris);

        $docId = $this->uploadDocx()->assertCreated()->json('data.id');
        $this->postJson("/internal/lpj-documents/{$docId}/extract")->assertOk();
        $this->putJson("/internal/lpj-documents/{$docId}/extraction", [
            'activity_title' => 'Siap Direvisi',
        ])->assertOk();
        $this->postJson("/internal/lpj-documents/{$docId}/verify")->assertOk();

        $revisionId = $this->postJson("/internal/lpj-documents/{$docId}/revise", [
            'document' => $this->makeValidDocx('revisi-pertama.docx'),
        ])->assertCreated()->json('data.id');

        $filesAfterFirstRevision = Storage::disk('local')->allFiles('lpj');
        $this->assertCount(2, $filesAfterFirstRevision);

        $this->postJson("/internal/lpj-documents/{$docId}/revise", [
            'document' => $this->makeValidDocx('revisi-kedua.docx'),
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Revisi untuk dokumen terverifikasi ini sudah dibuat atau sedang diproses.');

        $this->assertDatabaseCount('lpj_documents', 2);
        $this->assertDatabaseCount('lpj_document_versions', 2);
        $this->assertCount(2, Storage::disk('local')->allFiles('lpj'));
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $revisionId,
            'parent_document_id' => $docId,
            'revision_number' => 2,
        ]);

        try {
            DB::table('lpj_documents')->insert([
                'activity_id' => $this->activity->id,
                'parent_document_id' => $docId,
                'revision_number' => 2,
                'original_filename' => 'duplikat.docx',
                'file_path' => 'lpj/2026/12/duplikat.docx',
                'file_type' => 'docx',
                'file_size' => 10,
                'verification_status' => 'uploaded',
                'uploaded_by' => $this->sekretaris->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Unique revision constraint must reject duplicate parent/revision rows.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('UNIQUE constraint failed', $exception->getMessage());
        }
    }

    public function test_verified_lpj_and_version_history_are_immutable_through_model_and_database(): void
    {
        $this->actingAs($this->sekretaris);

        $docId = $this->uploadDocx()->assertCreated()->json('data.id');
        $this->postJson("/internal/lpj-documents/{$docId}/extract")->assertOk();
        $this->putJson("/internal/lpj-documents/{$docId}/extraction", [
            'activity_title' => 'Immutable Final',
        ])->assertOk();
        $this->postJson("/internal/lpj-documents/{$docId}/verify")->assertOk();

        $verified = LpjDocument::findOrFail($docId);
        $version = LpjDocumentVersion::where('lpj_document_id', $docId)->firstOrFail();

        try {
            $verified->update(['original_filename' => 'tampered.docx']);
            $this->fail('Verified LPJ must be immutable through the model.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        try {
            $verified->delete();
            $this->fail('Verified LPJ must not be deletable through the model.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('tidak dapat dihapus', $exception->getMessage());
        }

        try {
            $version->update(['original_filename' => 'tampered.docx']);
            $this->fail('LPJ version must be immutable through the model.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        try {
            $version->delete();
            $this->fail('LPJ version must not be deletable through the model.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        try {
            DB::table('lpj_documents')->where('id', $docId)->update(['original_filename' => 'tampered.docx']);
            $this->fail('Database trigger must reject verified LPJ updates.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        try {
            DB::table('lpj_document_versions')->where('id', $version->id)->delete();
            $this->fail('Database trigger must reject LPJ version deletes.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        $this->assertDatabaseHas('lpj_documents', [
            'id' => $docId,
            'verification_status' => 'verified',
            'original_filename' => 'lpj.docx',
        ]);
        $this->assertDatabaseHas('lpj_document_versions', [
            'id' => $version->id,
            'original_filename' => 'lpj.docx',
        ]);
    }
}
