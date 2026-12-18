<?php

namespace Tests\Unit;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\FinancialTransaction;
use App\Models\LpjDocument;
use App\Models\Role;
use App\Services\LpjService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class LpjServiceTest extends TestCase
{
    use RefreshDatabase;

    private LpjService $service;
    private Admin $admin;
    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $this->service = $this->app->make(LpjService::class);
        $this->admin = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris',
            'email' => 'lpj.unit@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $this->activity = Activity::create([
            'title' => 'Kegiatan Unit LPJ',
            'status' => 'completed',
        ]);
    }

    public function test_upload_is_stored_on_private_disk_and_recorded_without_finance_mutation(): void
    {
        $file = UploadedFile::fake()->createWithContent('lpj-unit.pdf', '%PDF-1.4 unit test');

        $document = $this->service->store($file, $this->activity->id, $this->admin);

        $this->assertStringStartsWith('lpj/', $document->file_path);
        Storage::disk('local')->assertExists($document->file_path);
        $this->assertSame('uploaded', $document->verification_status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'upload',
            'module' => 'lpj_documents',
            'target_id' => $document->id,
        ]);
        $this->assertSame(0, FinancialTransaction::count());
    }

    public function test_docx_extraction_parses_reviewable_fields(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'lpj') . '.docx';
        $zip = new ZipArchive();
        $zip->open($temp, ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', '<w:document><w:body>'
            . '<w:p><w:t>Nama Kegiatan: Rapat Unit</w:t></w:p>'
            . '<w:p><w:t>Lokasi: Aula</w:t></w:p>'
            . '<w:p><w:t>Penanggung Jawab: Sekretaris</w:t></w:p>'
            . '<w:p><w:t>Kendala: Waktu singkat</w:t></w:p>'
            . '<w:p><w:t>Solusi: Koordinasi awal</w:t></w:p>'
            . '</w:body></w:document>');
        $zip->close();

        $path = 'lpj/2026/12/' . uniqid('doc', true) . '.docx';
        Storage::disk('local')->put($path, file_get_contents($temp));
        unlink($temp);

        $document = LpjDocument::create([
            'activity_id' => $this->activity->id,
            'original_filename' => 'rapat.docx',
            'file_path' => $path,
            'file_type' => 'docx',
            'file_size' => Storage::disk('local')->size($path),
            'verification_status' => 'uploaded',
            'uploaded_by' => $this->admin->id,
        ]);

        $extraction = $this->service->extract($document, $this->admin);

        $this->assertSame('Rapat Unit', $extraction->activity_title);
        $this->assertSame('Aula', $extraction->location);
        $this->assertSame('Sekretaris', $extraction->responsible_person);
        $this->assertStringContainsString('Waktu singkat', (string) $extraction->obstacles);
        $this->assertSame('extracted', $document->fresh()->verification_status);
        $this->assertSame(0, FinancialTransaction::count());
    }

    public function test_extraction_guards_and_verification_are_enforced(): void
    {
        $document = LpjDocument::create([
            'activity_id' => $this->activity->id,
            'original_filename' => 'belum.docx',
            'file_path' => 'lpj/2026/12/missing.docx',
            'file_type' => 'docx',
            'file_size' => 10,
            'verification_status' => 'uploaded',
            'uploaded_by' => $this->admin->id,
        ]);

        try {
            $this->service->verify($document, $this->admin);
            $this->fail('Verification without extraction must be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('belum diekstraksi', $e->getMessage());
        }
    }

    public function test_download_path_rejects_traversal_outside_private_storage(): void
    {
        $document = LpjDocument::create([
            'activity_id' => $this->activity->id,
            'original_filename' => 'berbahaya.pdf',
            'file_path' => '../../../.env',
            'file_type' => 'pdf',
            'file_size' => 10,
            'verification_status' => 'uploaded',
            'uploaded_by' => $this->admin->id,
        ]);

        $this->expectException(RuntimeException::class);

        $this->service->downloadPath($document);
    }
}
