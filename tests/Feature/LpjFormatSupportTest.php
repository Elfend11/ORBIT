<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\LpjDocument;
use App\Models\Role;
use App\Services\LpjService;
use Database\Seeders\RoleSeeder;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory as WordIoFactory;
use PhpOffice\PhpWord\PhpWord;
use RuntimeException;
use Tests\TestCase;

class LpjFormatSupportTest extends TestCase
{
    use RefreshDatabase;

    private Admin $sekretaris;
    private Activity $activity;

    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');

        $this->sekretaris = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris Format LPJ',
            'email' => 'sekretaris-format@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->activity = Activity::create([
            'title' => 'Kegiatan Format LPJ',
            'status' => 'completed',
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    public function test_real_pdf_is_validated_stored_and_extracted(): void
    {
        $this->actingAs($this->sekretaris);

        $file = $this->makeRealPdf(implode("\n", [
            'Nama Kegiatan: Rapat Anggaran',
            'Tanggal: 20 Desember 2026',
            'Lokasi: Aula Kampus',
            'Penanggung Jawab: Budi Santoso',
            'Hasil Kegiatan: Rapat berjalan lancar',
        ]));

        $upload = $this->post('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $file,
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.file_type', 'pdf')
            ->assertJsonPath('data.verification_status', 'uploaded');

        $document = LpjDocument::findOrFail($upload->json('data.id'));
        Storage::disk('local')->assertExists($document->file_path);

        $this->postJson("/internal/lpj-documents/{$document->id}/extract")
            ->assertOk()
            ->assertJsonPath('data.activity_title', 'Rapat Anggaran')
            ->assertJsonPath('data.location', 'Aula Kampus');

        $this->assertDatabaseHas('lpj_documents', [
            'id' => $document->id,
            'verification_status' => 'extracted',
            'file_type' => 'pdf',
        ]);
    }

    public function test_real_docx_is_validated_stored_and_extracted(): void
    {
        $this->actingAs($this->sekretaris);

        $file = $this->makeRealDocx(implode("\n", [
            'Nama Kegiatan: Pelatihan Kepemimpinan',
            'Tanggal: 21 Desember 2026',
            'Lokasi: Ruang Pertemuan',
            'Penanggung Jawab: Siti Aminah',
            'Hasil Kegiatan: Peserta memahami materi',
        ]));

        $upload = $this->post('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $file,
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.file_type', 'docx')
            ->assertJsonPath('data.verification_status', 'uploaded');

        $document = LpjDocument::findOrFail($upload->json('data.id'));
        Storage::disk('local')->assertExists($document->file_path);

        $this->postJson("/internal/lpj-documents/{$document->id}/extract")
            ->assertOk()
            ->assertJsonPath('data.activity_title', 'Pelatihan Kepemimpinan')
            ->assertJsonPath('data.location', 'Ruang Pertemuan');
    }

    public function test_legacy_doc_format_is_rejected_without_persisting_data(): void
    {
        $this->actingAs($this->sekretaris);

        $file = UploadedFile::fake()->create('lpj-lama.doc', 50, 'application/msword');

        $this->post('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $file,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['document']);

        $this->assertDatabaseCount('lpj_documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('lpj'));
    }

    public function test_mismatched_extension_and_mime_pair_is_rejected(): void
    {
        $this->actingAs($this->sekretaris);

        $cases = [
            UploadedFile::fake()->create('palsu.pdf', 50, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            UploadedFile::fake()->create('palsu.docx', 50, 'application/pdf'),
            UploadedFile::fake()->create('palsu.pdf', 50, 'application/msword'),
            UploadedFile::fake()->create('palsu.docx', 50, 'text/plain'),
        ];

        foreach ($cases as $file) {
            $this->post('/internal/lpj-documents', [
                'activity_id' => $this->activity->id,
                'document' => $file,
            ], ['Accept' => 'application/json'])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['document']);
        }

        $this->assertDatabaseCount('lpj_documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('lpj'));
    }

    public function test_corrupt_real_docx_is_rejected_as_invalid_mime(): void
    {
        $this->actingAs($this->sekretaris);

        $path = $this->tempFile();
        file_put_contents($path, 'bukan zip docx');
        $file = new UploadedFile(
            $path,
            'rusak.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );

        $this->post('/internal/lpj-documents', [
            'activity_id' => $this->activity->id,
            'document' => $file,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['document']);

        $this->assertDatabaseCount('lpj_documents', 0);
    }

    public function test_service_validation_rejects_legacy_doc_even_when_request_validation_is_bypassed(): void
    {
        $file = UploadedFile::fake()->create('lpj-lama.doc', 50, 'application/msword');
        $service = $this->app->make(LpjService::class);

        try {
            $service->store($file, $this->activity->id, $this->sekretaris);
            $this->fail('Service must reject legacy .doc files.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Format file LPJ tidak didukung', $exception->getMessage());
        }

        $this->assertDatabaseCount('lpj_documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('lpj'));
    }

    public function test_reupload_and_revise_reject_legacy_doc(): void
    {
        $this->actingAs($this->sekretaris);

        $rejected = LpjDocument::create([
            'activity_id' => $this->activity->id,
            'original_filename' => 'awal.pdf',
            'file_path' => 'lpj/2026/12/awal.pdf',
            'file_type' => 'pdf',
            'file_size' => 10,
            'verification_status' => 'rejected',
            'uploaded_by' => $this->sekretaris->id,
        ]);

        $verified = LpjDocument::create([
            'activity_id' => $this->activity->id,
            'original_filename' => 'final.pdf',
            'file_path' => 'lpj/2026/12/final.pdf',
            'file_type' => 'pdf',
            'file_size' => 10,
            'verification_status' => 'verified',
            'uploaded_by' => $this->sekretaris->id,
        ]);

        $doc = UploadedFile::fake()->create('lpj-lama.doc', 50, 'application/msword');

        $this->post("/internal/lpj-documents/{$rejected->id}/reupload", [
            'document' => $doc,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['document']);

        $this->post("/internal/lpj-documents/{$verified->id}/revise", [
            'document' => $doc,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['document']);

        $this->assertDatabaseCount('lpj_document_versions', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('lpj'));
    }

    private function makeRealPdf(string $text): UploadedFile
    {
        $dompdf = new Dompdf();
        $body = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $dompdf->loadHtml("<html><body><pre>{$body}</pre></body></html>", 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        $path = $this->tempFile();
        file_put_contents($path, $dompdf->output());

        return new UploadedFile($path, 'lpj-asli.pdf', 'application/pdf', null, true);
    }

    private function makeRealDocx(string $text): UploadedFile
    {
        $phpWord = new PhpWord();
        $section = $phpWord->addSection();
        foreach (explode("\n", $text) as $line) {
            $section->addText($line);
        }

        $path = $this->tempFile();
        WordIoFactory::createWriter($phpWord, 'Word2007')->save($path);

        return new UploadedFile(
            $path,
            'lpj-asli.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );
    }

    private function tempFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'orbit_lpj_test_');
        if ($path === false) {
            $this->fail('Unable to create temporary test file.');
        }

        $this->tempFiles[] = $path;

        return $path;
    }
}
