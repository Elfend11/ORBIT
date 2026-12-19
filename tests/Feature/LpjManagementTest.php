<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\LpjDocument;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class LpjManagementTest extends TestCase
{
    use RefreshDatabase;

    private Admin $ketua;
    private Admin $sekretaris;
    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->ketua = Admin::create([
            'role_id' => Role::where('name', 'ketua')->firstOrFail()->id,
            'name' => 'Ketua',
            'email' => 'ketua.m8@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris',
            'email' => 'sekretaris.m8@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->activity = Activity::create([
            'title' => 'Rapat Kerja',
            'status' => 'planned',
            'is_public' => false,
        ]);
    }

    public function test_guest_cannot_access_internal_lpj_documents(): void
    {
        $this->getJson('/internal/lpj-documents')->assertUnauthorized();
        $this->postJson('/internal/lpj-documents')->assertUnauthorized();
    }

    public function test_ketua_can_view_but_cannot_manage_lpj_documents(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);
        $upload = $this->uploadDocx();
        $upload->assertCreated();
        $docId = $upload->json('data.id');

        $this->actingAs($this->ketua);
        $this->getJson('/internal/lpj-documents')->assertOk();
        $this->getJson("/internal/lpj-documents/{$docId}")->assertOk();
        $this->getJson("/internal/lpj-documents/{$docId}/download")->assertOk();

        $this->postJson('/internal/lpj-documents', [])->assertForbidden();
        $this->postJson("/internal/lpj-documents/{$docId}/extract")->assertForbidden();
        $this->putJson("/internal/lpj-documents/{$docId}/extraction", [])->assertForbidden();
        $this->postJson("/internal/lpj-documents/{$docId}/verify")->assertForbidden();
    }

    public function test_sekretaris_can_upload_pdf_document_to_private_storage(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        $file = UploadedFile::fake()->create('lpj-kegiatan.pdf', 200, 'application/pdf');

        $response = $this->post('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $file,
        ], ['Accept' => 'application/json']);

        $response->assertCreated()
            ->assertJsonPath('data.original_filename', 'lpj-kegiatan.pdf')
            ->assertJsonPath('data.file_type', 'pdf')
            ->assertJsonPath('data.verification_status', 'uploaded')
            ->assertJsonPath('data.activity_id', $this->activity->id);

        $doc = LpjDocument::firstOrFail();
        Storage::disk('local')->assertExists($doc->file_path);
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $doc->id,
            'uploaded_by' => $this->sekretaris->id,
            'verification_status' => 'uploaded',
        ]);
    }

    public function test_sekretaris_can_upload_docx_document(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        $response = $this->uploadDocx();

        $response->assertCreated()
            ->assertJsonPath('data.file_type', 'docx')
            ->assertJsonPath('data.verification_status', 'uploaded');

        $doc = LpjDocument::firstOrFail();
        Storage::disk('local')->assertExists($doc->file_path);
    }

    public function test_upload_rejects_invalid_format(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        $file = UploadedFile::fake()->create('lpj.exe', 10, 'application/octet-stream');

        $this->post('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $file,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['document']);

        $this->assertDatabaseCount('lpj_documents', 0);
    }

    public function test_upload_rejects_oversized_file(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        $file = UploadedFile::fake()->create('lpj.pdf', 12000, 'application/pdf'); // 12MB

        $this->post('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $file,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['document']);
    }

    public function test_extract_docx_success_and_can_be_reviewed_and_verified(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        $docId = $this->uploadDocx()->assertCreated()->json('data.id');

        $extract = $this->postJson("/internal/lpj-documents/{$docId}/extract");
        $extract->assertOk()
            ->assertJsonPath('data.activity_title', 'Rapat Kerja Tahunan')
            ->assertJsonPath('data.location', 'Aula Kampus');

        $this->assertDatabaseHas('lpj_documents', [
            'id' => $docId,
            'verification_status' => 'extracted',
        ]);
        $this->assertDatabaseHas('lpj_extractions', [
            'lpj_document_id' => $docId,
            'responsible_person' => 'Budi Santoso',
        ]);
        $this->assertDatabaseHas('lpj_committee_members', [
            'member_name' => 'Siti Aminah',
            'role_name' => 'Sekretaris',
        ]);
        $this->assertDatabaseHas('lpj_financial_items', [
            'type' => 'income',
            'description' => 'Dana sponsor',
        ]);

        // Review/correction by Sekretaris
        $review = $this->putJson("/internal/lpj-documents/{$docId}/extraction", [
            'activity_title' => 'Rapat Kerja Tahunan (Revisi)',
            'location' => 'Aula Utama Kampus',
            'committee_members' => [
                ['member_name' => 'Siti Aminah', 'role_name' => 'Sekretaris'],
                ['member_name' => 'Andi Wijaya', 'role_name' => 'Bendahara'],
            ],
            'financial_items' => [
                ['type' => 'income', 'description' => 'Dana sponsor', 'amount' => 1500000],
                ['type' => 'expense', 'description' => 'Konsumsi', 'amount' => 500000],
            ],
        ]);

        $review->assertOk()
            ->assertJsonPath('data.activity_title', 'Rapat Kerja Tahunan (Revisi)')
            ->assertJsonPath('data.location', 'Aula Utama Kampus');

        $this->assertDatabaseCount('lpj_committee_members', 2);
        $this->assertDatabaseHas('lpj_financial_items', [
            'description' => 'Konsumsi',
            'type' => 'expense',
        ]);

        // Verification
        $verify = $this->postJson("/internal/lpj-documents/{$docId}/verify");
        $verify->assertOk()
            ->assertJsonPath('data.verification_status', 'verified')
            ->assertJsonPath('data.extraction.verified_by', $this->sekretaris->id);

        $this->assertDatabaseHas('lpj_documents', [
            'id' => $docId,
            'verification_status' => 'verified',
        ]);

        $this->assertNotNull(LpjDocument::find($docId)->extraction->verified_at);

        // Audit logs recorded
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'upload',
            'module' => 'lpj_documents',
            'target_id' => $docId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'extract',
            'module' => 'lpj_documents',
            'target_id' => $docId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'review_extraction',
            'module' => 'lpj_documents',
            'target_id' => $docId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'verify_extraction',
            'module' => 'lpj_documents',
            'target_id' => $docId,
        ]);
    }

    public function test_extraction_failure_is_handled_gracefully(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        // Create a broken DOCX (invalid zip content) but valid extension/mime
        $file = UploadedFile::fake()->createWithContent('rusak.docx', 'bukan zip docx');
        $response = $this->post('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $file,
        ], ['Accept' => 'application/json']);
        $response->assertCreated();
        $docId = $response->json('data.id');

        $extract = $this->postJson("/internal/lpj-documents/{$docId}/extract");
        $extract->assertStatus(422)
            ->assertJsonPath('message', 'Ekstraksi LPJ gagal.');

        $this->assertDatabaseHas('lpj_documents', [
            'id' => $docId,
            'verification_status' => 'rejected',
        ]);

        $doc = LpjDocument::with('extraction')->findOrFail($docId);
        $this->assertNotNull($doc->extraction);
        $this->assertArrayHasKey('error', $doc->extraction->raw_payload ?? []);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'extract_failed',
            'module' => 'lpj_documents',
            'target_id' => $docId,
        ]);
    }

    public function test_lpj_extraction_does_not_create_financial_transactions(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        $category = FinancialCategory::create(['name' => 'Dana Kegiatan', 'type' => 'income']);
        // baseline count
        $this->assertDatabaseCount('financial_transactions', 0);

        $docId = $this->uploadDocx()->assertCreated()->json('data.id');
        $this->postJson("/internal/lpj-documents/{$docId}/extract")->assertOk();
        $this->putJson("/internal/lpj-documents/{$docId}/extraction", ['activity_title' => 'Reviewed Title'])->assertOk();
        $this->postJson("/internal/lpj-documents/{$docId}/verify")->assertOk();

        // No financial transactions created automatically by LPJ flow
        $this->assertDatabaseCount('financial_transactions', 0);
        // Financial items are stored as LPJ extraction data (separate table)
        $this->assertDatabaseHas('lpj_financial_items', ['description' => 'Dana sponsor']);

        // Category still unused
        $this->assertSame(0, FinancialTransaction::where('category_id', $category->id)->count());
    }

    public function test_download_denies_unauthenticated_and_allows_authorized_roles(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);
        $docId = $this->uploadDocx()->assertCreated()->json('data.id');

        auth()->logout();
        $this->getJson("/internal/lpj-documents/{$docId}/download")->assertUnauthorized();

        $this->actingAs($this->ketua);
        $this->getJson("/internal/lpj-documents/{$docId}/download")->assertOk();
    }

    public function test_cannot_verify_before_extraction(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);
        $docId = $this->uploadDocx()->assertCreated()->json('data.id');

        $this->postJson("/internal/lpj-documents/{$docId}/verify")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Dokumen belum diekstraksi sehingga tidak dapat diverifikasi.');
    }

    private function uploadDocx()
    {
        $file = $this->makeDocxUpload('lpj.docx', $this->sampleLpjText());

        return $this->post('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $file,
        ], ['Accept' => 'application/json']);
    }

    private function makeDocxUpload(string $name, string $text): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'lpj');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');

        $paragraphs = '';
        foreach (preg_split('/\n/', $text) as $line) {
            $escaped = htmlspecialchars($line, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $paragraphs .= '<w:p><w:r><w:t xml:space="preserve">' . $escaped . '</w:t></w:r></w:p>';
        }

        $documentXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:wpc="http://schemas.microsoft.com/office/word/2010/wordprocessingCanvas" '
            . 'xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006" '
            . 'xmlns:o="urn:schemas-microsoft-com:office:office" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
            . 'xmlns:m="http://schemas.openxmlformats.org/officeDocument/2006/math" '
            . 'xmlns:v="urn:schemas-microsoft-com:vml" '
            . 'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" '
            . 'xmlns:w10="urn:schemas-microsoft-com:office:word" '
            . 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
            . 'xmlns:w14="http://schemas.microsoft.com/office/word/2010/wordml" '
            . 'xmlns:wpg="http://schemas.microsoft.com/office/word/2010/wordprocessingGroup" '
            . 'xmlns:wpi="http://schemas.microsoft.com/office/word/2010/wordprocessingInk" '
            . 'xmlns:wne="http://schemas.microsoft.com/office/word/2006/wordml" '
            . 'xmlns:wps="http://schemas.microsoft.com/office/word/2010/wordprocessingShape">'
            . '<w:body>' . $paragraphs . '</w:body></w:document>';
        $zip->addFromString('word/document.xml', $documentXml);
        $zip->close();

        return new UploadedFile($tmp, $name, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }

    private function sampleLpjText(): string
    {
        return implode("\n", [
            'LAPORAN PERTANGGUNGJAWABAN',
            'Nama Kegiatan: Rapat Kerja Tahunan',
            'Tanggal: 10 Desember 2026',
            'Lokasi: Aula Kampus',
            'Penanggung Jawab: Budi Santoso',
            '',
            'Pelaksanaan dan Hasil:',
            'Kegiatan berjalan lancar dan dihadiri seluruh pengurus.',
            '',
            'Panitia:',
            '- Siti Aminah - Sekretaris',
            '- Andi Wijaya - Bendahara',
            '',
            'Kendala:',
            'Persiapan waktu mepet.',
            '',
            'Solusi:',
            'Menambah koordinasi panitia.',
            '',
            'Pemasukan:',
            '- Dana sponsor Rp 1.500.000',
            '',
            'Pengeluaran:',
            '- Konsumsi Rp 500.000',
            '',
            'Evaluasi dan Rekomendasi:',
            'Perlu persiapan lebih awal tahun depan.',
        ]);
    }
}
