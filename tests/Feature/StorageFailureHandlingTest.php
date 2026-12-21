<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Division;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\Member;
use App\Models\Role;
use App\Services\AuditLogService;
use App\Services\MediaService;
use App\Services\ReportService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class StorageFailureHandlingTest extends TestCase
{
    use RefreshDatabase;

    private Admin $sekretaris;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->sekretaris = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris Storage',
            'email' => 'sekretaris-storage@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    private function failingPutFileDisk(string $expectedPrefix): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        $disk->shouldReceive('delete')
            ->once()
            ->with(Mockery::on(fn ($path) => is_string($path) && str_starts_with($path, $expectedPrefix)))
            ->andReturn(true);

        Storage::set('local', $disk);
    }

    public function test_lpj_upload_storage_failure_returns_422_without_metadata_or_orphan_file(): void
    {
        Storage::fake('local');
        $this->failingPutFileDisk('lpj/');
        $this->actingAs($this->sekretaris);

        $activity = \App\Models\Activity::create([
            'title' => 'Kegiatan Storage LPJ',
            'status' => 'completed',
        ]);

        $this->postJson('/internal/lpj-documents', [
            'activity_id' => $activity->id,
            'document' => UploadedFile::fake()->createWithContent('lpj.pdf', '%PDF-1.4 storage'),
        ])->assertStatus(422)
            ->assertJsonPath('message', 'File gagal disimpan ke penyimpanan privat.');

        $this->assertDatabaseCount('lpj_documents', 0);
        $this->assertDatabaseCount('lpj_document_versions', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_member_photo_storage_failure_preserves_existing_photo_and_metadata(): void
    {
        Storage::fake('local');
        $oldPath = 'members/photos/2026/12/foto-lama.jpg';
        Storage::disk('local')->put($oldPath, 'foto lama');
        $fakeDisk = Storage::disk('local');

        $member = Member::create([
            'nim' => 'STORAGE-1',
            'full_name' => 'Anggota Storage',
            'generation' => 2026,
            'division_id' => Division::create(['name' => 'Divisi Storage'])->id,
            'status' => 'active',
            'photo_path' => $oldPath,
        ]);

        $this->failingPutFileDisk('members/photos/');
        $this->actingAs($this->sekretaris);

        $this->postJson("/internal/members/{$member->id}/photo", [
            'photo' => UploadedFile::fake()->image('baru.jpg', 20, 20),
        ])->assertStatus(422)
            ->assertJsonPath('message', 'File gagal disimpan ke penyimpanan privat.');

        $this->assertSame($oldPath, $member->fresh()->photo_path);
        $this->assertTrue($fakeDisk->exists($oldPath));
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'upload_photo',
            'module' => 'members',
            'target_id' => $member->id,
        ]);
    }

    public function test_finance_attachment_storage_failure_returns_422_without_metadata(): void
    {
        Storage::fake('local');
        $this->failingPutFileDisk('finance/');

        $category = FinancialCategory::create(['name' => 'Dana Storage', 'type' => 'income']);
        $transaction = FinancialTransaction::create([
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 10000,
            'transaction_date' => '2026-12-01',
            'description' => 'Transaksi storage',
            'created_by' => $this->sekretaris->id,
        ]);

        $this->actingAs($this->sekretaris);

        $this->post("/internal/finance/transactions/{$transaction->id}/attachments", [
            'attachment' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'File gagal disimpan ke penyimpanan privat.');

        $this->assertDatabaseCount('financial_attachments', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_report_generation_storage_failure_returns_generic_500_without_metadata(): void
    {
        Storage::fake('local');

        $disk = Mockery::mock();
        $disk->shouldReceive('put')->once()->andReturn(false);
        $disk->shouldReceive('delete')
            ->once()
            ->with(Mockery::on(fn ($path) => is_string($path) && str_starts_with($path, 'reports/')))
            ->andReturn(true);
        Storage::set('local', $disk);

        $this->actingAs($this->sekretaris);

        $this->postJson('/internal/reports/generate', [
            'title' => 'Laporan Storage Gagal',
            'report_type' => 'organization_summary',
            'sources' => ['work_programs'],
        ])->assertStatus(500)
            ->assertJsonPath('message', 'Laporan gagal dibuat. Silakan coba lagi.');

        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_report_json_encoding_failure_does_not_write_file_or_metadata(): void
    {
        Storage::fake('local');
        $service = $this->app->make(ReportService::class);

        try {
            $service->generate([
                'title' => "Laporan-\xB1\x31",
                'report_type' => 'organization_summary',
                'sources' => ['work_programs'],
            ], $this->sekretaris);
            $this->fail('Invalid UTF-8 payload must fail JSON encoding.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Konten laporan JSON gagal disusun.', $exception->getMessage());
        }

        $this->assertDatabaseCount('reports', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('reports'));
    }

    public function test_member_photo_database_failure_removes_new_file_and_keeps_old_file(): void
    {
        Storage::fake('local');
        $oldPath = 'members/photos/2026/12/foto-lama.jpg';
        Storage::disk('local')->put($oldPath, 'foto lama');

        $member = Member::create([
            'nim' => 'STORAGE-2',
            'full_name' => 'Anggota Storage DB',
            'generation' => 2026,
            'division_id' => Division::create(['name' => 'Divisi Storage DB'])->id,
            'status' => 'active',
            'photo_path' => $oldPath,
        ]);

        $this->mock(AuditLogService::class, function ($mock): void {
            $mock->shouldReceive('record')->andThrow(new RuntimeException('simulasi kegagalan database'));
        });

        $service = $this->app->make(MediaService::class);

        try {
            $service->uploadMemberPhoto($member, UploadedFile::fake()->image('baru.jpg', 20, 20), $this->sekretaris);
            $this->fail('Database failure must be propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('simulasi kegagalan database', $exception->getMessage());
        }

        $this->assertSame($oldPath, $member->fresh()->photo_path);
        $this->assertSame([$oldPath], Storage::disk('local')->allFiles('members/photos'));
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_media_replacement_does_not_delete_old_paths_outside_allowed_directory(): void
    {
        Storage::fake('local');
        $siblingPath = 'members/photos-other/lama.jpg';
        $financePath = 'finance/2026/12/bukti-lama.pdf';
        Storage::disk('local')->put($siblingPath, 'foto tetangga');
        Storage::disk('local')->put($financePath, 'bukti keuangan');

        $member = Member::create([
            'nim' => 'STORAGE-3',
            'full_name' => 'Anggota Storage Cleanup',
            'generation' => 2026,
            'division_id' => Division::create(['name' => 'Divisi Storage Cleanup'])->id,
            'status' => 'active',
            'photo_path' => $siblingPath,
        ]);

        $this->actingAs($this->sekretaris);
        $service = $this->app->make(MediaService::class);

        $newPhoto = $service->uploadMemberPhoto(
            $member,
            UploadedFile::fake()->image('baru.jpg', 20, 20),
            $this->sekretaris
        );
        $this->assertStringStartsWith('members/photos/', $newPhoto->photo_path);
        Storage::disk('local')->assertExists($newPhoto->photo_path);
        Storage::disk('local')->assertExists($siblingPath);

        $newPhoto->update(['photo_path' => 'members/photos/../../finance/2026/12/bukti-lama.pdf']);
        $replaced = $service->uploadMemberPhoto(
            $newPhoto,
            UploadedFile::fake()->image('baru-2.jpg', 20, 20),
            $this->sekretaris
        );

        Storage::disk('local')->assertExists($replaced->photo_path);
        Storage::disk('local')->assertExists($financePath);
    }
}
