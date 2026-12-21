<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Evaluation;
use App\Models\FinancialAttachment;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\LpjDocument;
use App\Models\Member;
use App\Models\MemberPublication;
use App\Models\OrganizationProfile;
use App\Models\Position;
use App\Models\PublicContent;
use App\Models\Role;
use App\Models\Task;
use App\Models\WorkProgram;
use App\Policies\AuditLogPolicy;
use App\Policies\OperationalPolicy;
use App\Services\AuditLogService;
use App\Services\LpjService;
use App\Services\ReportService;
use App\Support\PrivateFile;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class QualityAssuranceTest extends TestCase
{
    use RefreshDatabase;

    private Admin $ketua;
    private Admin $sekretaris;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->ketua = Admin::create([
            'role_id' => Role::where('name', 'ketua')->firstOrFail()->id,
            'name' => 'QA Ketua',
            'email' => 'qa-ketua@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $this->sekretaris = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'QA Sekretaris',
            'email' => 'qa-sekretaris@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function writeEndpoints(): array
    {
        return [
            ['post', '/internal/divisions'],
            ['put', '/internal/divisions/999999'],
            ['delete', '/internal/divisions/999999'],
            ['post', '/internal/positions'],
            ['put', '/internal/positions/999999'],
            ['delete', '/internal/positions/999999'],
            ['post', '/internal/members'],
            ['put', '/internal/members/999999'],
            ['delete', '/internal/members/999999'],
            ['post', '/internal/work-programs'],
            ['put', '/internal/work-programs/999999'],
            ['delete', '/internal/work-programs/999999'],
            ['post', '/internal/work-programs/999999/adjust-progress'],
            ['post', '/internal/work-programs/999999/tasks'],
            ['put', '/internal/tasks/999999'],
            ['delete', '/internal/tasks/999999'],
            ['post', '/internal/activities'],
            ['put', '/internal/activities/999999'],
            ['delete', '/internal/activities/999999'],
            ['post', '/internal/lpj-documents'],
            ['post', '/internal/lpj-documents/999999/extract'],
            ['put', '/internal/lpj-documents/999999/extraction'],
            ['post', '/internal/lpj-documents/999999/verify'],
            ['post', '/internal/finance/categories'],
            ['put', '/internal/finance/categories/999999'],
            ['delete', '/internal/finance/categories/999999'],
            ['post', '/internal/finance/transactions'],
            ['put', '/internal/finance/transactions/999999'],
            ['delete', '/internal/finance/transactions/999999'],
            ['post', '/internal/finance/transactions/999999/attachments'],
            ['delete', '/internal/finance/attachments/999999'],
            ['post', '/internal/evaluations'],
            ['put', '/internal/evaluations/999999'],
            ['delete', '/internal/evaluations/999999'],
            ['post', '/internal/public-contents'],
            ['put', '/internal/public-contents/999999'],
            ['delete', '/internal/public-contents/999999'],
            ['post', '/internal/reports/generate'],
            ['put', '/internal/reports/999999'],
            ['delete', '/internal/reports/999999'],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function readEndpoints(): array
    {
        return [
            '/internal/me',
            '/internal/dashboard/summary',
            '/internal/audit-logs',
            '/internal/divisions',
            '/internal/positions',
            '/internal/members',
            '/internal/work-programs',
            '/internal/activities',
            '/internal/lpj-documents',
            '/internal/finance/categories',
            '/internal/finance/transactions',
            '/internal/finance/summary',
            '/internal/evaluations',
            '/internal/public-contents',
            '/internal/reports',
        ];
    }

    public function test_guest_is_denied_on_all_internal_endpoints(): void
    {
        foreach ($this->readEndpoints() as $uri) {
            $this->getJson($uri)->assertUnauthorized();
        }

        foreach ($this->writeEndpoints() as [$method, $uri]) {
            $this->json(strtoupper($method), $uri)->assertUnauthorized();
        }
    }

    public function test_ketua_has_read_only_access_to_all_internal_endpoints(): void
    {
        $this->actingAs($this->ketua);

        foreach ($this->readEndpoints() as $uri) {
            $this->getJson($uri)->assertOk();
        }

        foreach ($this->writeEndpoints() as [$method, $uri]) {
            $status = $this->json(strtoupper($method), $uri)->status();

            // A 404 means route model binding found no resource, so no write can occur.
            $this->assertContains($status, [403, 404], "Ketua reached {$method} {$uri} with status {$status}");
        }
    }

    public function test_sekretaris_is_not_blocked_by_write_middleware_on_any_endpoint(): void
    {
        $this->actingAs($this->sekretaris);

        foreach ($this->writeEndpoints() as [$method, $uri]) {
            $status = $this->json(strtoupper($method), $uri)->status();

            $this->assertContains($status, [200, 201, 204, 404, 422], "Unexpected status {$status} for {$method} {$uri}");
        }
    }

    public function test_inactive_admin_login_is_rejected_and_session_is_cleared(): void
    {
        $inactive = Admin::create([
            'role_id' => $this->sekretaris->role_id,
            'name' => 'Nonaktif',
            'email' => 'qa-inactive@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => false,
        ]);

        $oldSessionId = session()->getId();

        $this->postJson('/auth/login', [
            'email' => $inactive->email,
            'password' => 'password123',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);

        $this->assertGuest();
        $this->assertNotSame($oldSessionId, session()->getId());
        $this->assertDatabaseMissing('audit_logs', [
            'admin_id' => $inactive->id,
            'action' => 'login',
        ]);
    }

    public function test_public_payloads_do_not_expose_sensitive_member_fields(): void
    {
        OrganizationProfile::create([
            'name' => 'ORBIT QA',
            'tagline' => 'Tagline',
            'vision' => 'Visi',
            'mission' => 'Misi',
        ]);
        Division::create(['name' => 'IT', 'description' => 'Divisi']);
        Position::create(['name' => 'Ketua', 'level' => 1]);

        $member = Member::create([
            'nim' => 'RAHASIA-NIM-001',
            'full_name' => 'Anggota Publik QA',
            'email' => 'rahasia@orbit.local',
            'phone' => '081111111111',
            'generation' => 2026,
            'status' => 'active',
            'full_bio' => 'Biodata privat lengkap',
        ]);
        MemberPublication::create([
            'member_id' => $member->id,
            'is_published' => true,
            'public_bio' => 'Bio publik ringkas',
        ]);

        Activity::create(['title' => 'Kegiatan Publik QA', 'status' => 'completed', 'is_public' => true]);
        PublicContent::create([
            'title' => 'Konten Publik QA',
            'slug' => 'konten-publik-qa',
            'content' => 'Isi konten',
            'status' => 'published',
        ]);

        foreach (['/public/organization', '/public/members', '/public/members/statistics', '/public/activities', '/public/contents', '/public/contents/konten-publik-qa'] as $uri) {
            $body = $this->getJson($uri)->assertOk()->getContent();

            // Member-specific private fields must never appear in any public payload.
            foreach (['nim', 'full_bio'] as $key) {
                $this->assertStringNotContainsString('"' . $key . '"', $body, "Sensitive key {$key} leaked at {$uri}");
            }
            foreach (['RAHASIA-NIM-001', 'rahasia@orbit.local', '081111111111', 'Biodata privat lengkap'] as $value) {
                $this->assertStringNotContainsString($value, $body, "Sensitive value leaked at {$uri}");
            }

            // Contact fields are public on the organization profile, but not on members.
            if ($uri === '/public/members') {
                $this->assertStringNotContainsString('"email"', $body);
                $this->assertStringNotContainsString('"phone"', $body);
            }
        }
    }

    public function test_malformed_filter_inputs_are_rejected_with_validation_errors(): void
    {
        $this->actingAs($this->sekretaris);

        $cases = [
            '/internal/finance/transactions?date_from=not-a-date',
            '/internal/finance/transactions?type=invalid',
            '/internal/finance/transactions?category_id=abc',
            '/internal/finance/categories?type=invalid',
            '/internal/finance/summary?date_to=not-a-date',
            '/internal/evaluations?date_from=not-a-date',
            '/internal/evaluations?activity_id=abc',
            '/internal/reports?date_from=not-a-date',
            '/internal/reports?per_page=999999',
            '/internal/lpj-documents?status=invalid',
            '/internal/lpj-documents?activity_id=abc',
        ];

        foreach ($cases as $uri) {
            $this->getJson($uri)->assertStatus(422);
        }
    }

    public function test_work_program_delete_is_blocked_while_dependent_records_exist(): void
    {
        $this->actingAs($this->sekretaris);

        $program = WorkProgram::create([
            'title' => 'Program dengan Relasi',
            'period_year' => 2026,
            'created_by' => $this->sekretaris->id,
        ]);
        Task::create([
            'work_program_id' => $program->id,
            'title' => 'Tugas Dependen',
            'status' => 'Belum Dikerjakan',
        ]);

        $this->deleteJson("/internal/work-programs/{$program->id}")->assertStatus(422);
        $this->assertDatabaseHas('work_programs', ['id' => $program->id]);

        $task = Task::where('work_program_id', $program->id)->firstOrFail();
        $task->delete();

        Evaluation::create([
            'work_program_id' => $program->id,
            'results' => 'Evaluasi dependen',
            'created_by' => $this->sekretaris->id,
        ]);

        $this->deleteJson("/internal/work-programs/{$program->id}")->assertStatus(422);
        $this->assertDatabaseHas('work_programs', ['id' => $program->id]);
    }

    public function test_activity_delete_is_blocked_while_evaluation_exists(): void
    {
        $this->actingAs($this->sekretaris);

        $activity = Activity::create([
            'title' => 'Kegiatan dengan Evaluasi',
            'status' => 'completed',
        ]);
        Evaluation::create([
            'activity_id' => $activity->id,
            'results' => 'Hasil evaluasi',
            'created_by' => $this->sekretaris->id,
        ]);

        $this->deleteJson("/internal/activities/{$activity->id}")->assertStatus(422);
        $this->assertDatabaseHas('activities', ['id' => $activity->id]);
    }

    public function test_changing_task_status_away_from_selesai_clears_verification_metadata(): void
    {
        $this->actingAs($this->sekretaris);

        $program = WorkProgram::create([
            'title' => 'Program Verifikasi',
            'period_year' => 2026,
            'created_by' => $this->sekretaris->id,
        ]);
        $task = Task::create([
            'work_program_id' => $program->id,
            'title' => 'Tugas Verifikasi',
            'status' => 'Selesai',
            'verified_at' => now(),
            'verified_by' => $this->sekretaris->id,
        ]);

        $this->putJson("/internal/tasks/{$task->id}", ['status' => 'Sedang Dikerjakan'])->assertOk();

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'verified_at' => null,
            'verified_by' => null,
        ]);

        $this->putJson("/internal/tasks/{$task->id}", ['status' => 'Selesai'])
            ->assertStatus(422)->assertJsonValidationErrors(['status']);

        $this->putJson("/internal/tasks/{$task->id}", ['status' => 'Menunggu Verifikasi'])
            ->assertOk()->assertJsonPath('data.status', 'Menunggu Verifikasi');

        $this->postJson("/internal/tasks/{$task->id}/verify")
            ->assertOk()->assertJsonPath('data.status', 'Selesai');

        $updated = $task->fresh();
        $this->assertNotNull($updated->verified_at);
        $this->assertSame($this->sekretaris->id, $updated->verified_by);
    }

    public function test_private_file_helper_contains_paths_and_sanitizes_download_names(): void
    {
        Storage::fake('local');

        try {
            PrivateFile::path('../../../.env');
            $this->fail('Path traversal must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('penyimpanan privat', $exception->getMessage());
        }

        Storage::disk('local')->put('lpj/aman.pdf', 'isi');

        $this->assertStringEndsWith('lpj' . DIRECTORY_SEPARATOR . 'aman.pdf', PrivateFile::path('lpj/aman.pdf'));
        $this->assertSame('evil.pdf', PrivateFile::downloadName('../../../evil.pdf'));
        $this->assertSame('lampiran', PrivateFile::downloadName('', 'lampiran'));
        $this->assertSame('laporan-final.pdf', PrivateFile::downloadName("laporan\0-final.pdf"));
    }

    public function test_private_file_delete_enforces_canonical_containment(): void
    {
        Storage::fake('local');

        Storage::disk('local')->put('members/photos/2026/12/foto.jpg', 'foto');
        Storage::disk('local')->put('members/photos-other/foto.jpg', 'tetangga');
        Storage::disk('local')->put('finance/2026/12/bukti.pdf', 'bukti');
        Storage::disk('local')->put('organization/logo/2026/12/logo.png', 'logo');

        $this->assertTrue(PrivateFile::delete('members/photos/2026/12/foto.jpg', 'members/photos'));
        Storage::disk('local')->assertMissing('members/photos/2026/12/foto.jpg');

        // Prefix collisions must not allow deleting a sibling directory.
        $this->assertFalse(PrivateFile::delete('members/photos-other/foto.jpg', 'members/photos'));
        Storage::disk('local')->assertExists('members/photos-other/foto.jpg');

        $unsafePaths = [
            '../finance/2026/12/bukti.pdf',
            'finance/../../finance/2026/12/bukti.pdf',
            'finance/./2026/12/bukti.pdf',
            'finance//2026/12/bukti.pdf',
            '/finance/2026/12/bukti.pdf',
            'finance\\2026\\12\\bukti.pdf',
            "finance/2026/12/bukti.pdf\0.pdf",
            'C:/finance/2026/12/bukti.pdf',
            'finance/2026/12/tidak-ada.pdf',
            'finance/2026/12',
        ];

        foreach ($unsafePaths as $unsafePath) {
            $this->assertFalse(
                PrivateFile::delete($unsafePath, 'finance'),
                "Path must be rejected: {$unsafePath}"
            );
        }

        Storage::disk('local')->assertExists('finance/2026/12/bukti.pdf');

        // File resolves inside root but outside the allowed directory.
        $this->assertFalse(PrivateFile::delete('organization/logo/2026/12/logo.png', 'organization/other'));
        $this->assertFalse(PrivateFile::delete('organization/logo/2026/12/logo.png', 'missing-directory'));
        Storage::disk('local')->assertExists('organization/logo/2026/12/logo.png');

        // Without an allowed directory, canonical root containment still applies.
        $this->assertTrue(PrivateFile::delete('finance/2026/12/bukti.pdf'));
        Storage::disk('local')->assertMissing('finance/2026/12/bukti.pdf');

        $outsideFile = tempnam(sys_get_temp_dir(), 'orbit_outside_');
        $this->assertIsString($outsideFile);
        file_put_contents($outsideFile, 'rahasia');
        $linkPath = Storage::disk('local')->path('finance/escape.pdf');
        @unlink($linkPath);

        if (@symlink($outsideFile, $linkPath)) {
            $this->assertFalse(PrivateFile::delete('finance/escape.pdf', 'finance'));
            $this->assertFileExists($outsideFile);
            @unlink($linkPath);
        }

        @unlink($outsideFile);
    }

    public function test_audit_policies_are_registered_and_remain_read_only(): void
    {
        $this->assertInstanceOf(AuditLogPolicy::class, Gate::getPolicyFor(AuditLog::class));
        $this->assertInstanceOf(OperationalPolicy::class, Gate::getPolicyFor(WorkProgram::class));

        $log = AuditLog::create([
            'admin_id' => $this->sekretaris->id,
            'role_name' => 'sekretaris',
            'action' => 'create',
            'module' => 'members',
            'target_id' => 1,
        ]);

        foreach ([$this->ketua, $this->sekretaris] as $admin) {
            $this->assertFalse($admin->can('update', $log));
            $this->assertFalse($admin->can('delete', $log));
        }

        $this->assertFalse($this->ketua->can('create', WorkProgram::class));
        $this->assertTrue($this->sekretaris->can('create', WorkProgram::class));
    }

    public function test_extraction_failure_response_does_not_leak_internal_error_details(): void
    {
        Storage::fake('local');

        $document = LpjDocument::create([
            'activity_id' => Activity::create(['title' => 'Kegiatan LPJ QA', 'status' => 'completed'])->id,
            'original_filename' => 'rapat.pdf',
            'file_path' => 'lpj/2026/12/rapat.pdf',
            'file_type' => 'pdf',
            'file_size' => 10,
            'verification_status' => 'uploaded',
            'uploaded_by' => $this->sekretaris->id,
        ]);

        $this->mock(LpjService::class, function ($mock): void {
            $mock->shouldReceive('extract')->andThrow(new RuntimeException('RAHASIA-ERROR-EKSTRAKSI'));
        });

        $this->actingAs($this->sekretaris);

        $response = $this->postJson("/internal/lpj-documents/{$document->id}/extract")->assertStatus(422);

        $response->assertJsonPath('message', 'Ekstraksi LPJ gagal.');
        $this->assertStringNotContainsString('error', $response->getContent());
        $this->assertStringNotContainsString('RAHASIA-ERROR-EKSTRAKSI', $response->getContent());
    }

    public function test_report_generation_failure_returns_generic_message(): void
    {
        $this->mock(ReportService::class, function ($mock): void {
            $mock->shouldReceive('generate')->andThrow(new RuntimeException('RAHASIA-ERROR-LAPORAN'));
        });

        $this->actingAs($this->sekretaris);

        $response = $this->postJson('/internal/reports/generate', [
            'title' => 'Laporan QA',
            'report_type' => 'organization_summary',
        ])->assertStatus(500);

        $response->assertJsonPath('message', 'Laporan gagal dibuat. Silakan coba lagi.');
        $this->assertStringNotContainsString('RAHASIA-ERROR-LAPORAN', $response->getContent());
    }

    public function test_failed_lpj_upload_transaction_removes_orphaned_file(): void
    {
        Storage::fake('local');

        $this->mock(AuditLogService::class, function ($mock): void {
            $mock->shouldReceive('record')->andThrow(new RuntimeException('simulasi kegagalan database'));
        });

        $service = $this->app->make(LpjService::class);
        $activity = Activity::create(['title' => 'Kegiatan Orphan QA', 'status' => 'completed']);
        $file = UploadedFile::fake()->createWithContent('lpj.pdf', '%PDF-1.4 qa');

        try {
            $service->store($file, $activity->id, $this->sekretaris);
            $this->fail('Failed transaction must be propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('simulasi kegagalan database', $exception->getMessage());
        }

        Storage::disk('local')->assertDirectoryEmpty('lpj');
        $this->assertDatabaseCount('lpj_documents', 0);
    }

    public function test_private_storage_is_not_exposed_by_framework_storage_routes(): void
    {
        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
        $this->assertFalse(Route::has('storage.local'));
        $this->assertFalse(Route::has('storage.local.upload'));
    }

    public function test_private_download_endpoints_enforce_auth_and_sanitize_filenames(): void
    {
        Storage::fake('local');

        $activity = Activity::create(['title' => 'Kegiatan Download QA', 'status' => 'completed']);
        Storage::disk('local')->put('lpj/2026/12/aman.pdf', 'isi laporan');

        $document = LpjDocument::create([
            'activity_id' => $activity->id,
            'original_filename' => '../../../evil.pdf',
            'file_path' => 'lpj/2026/12/aman.pdf',
            'file_type' => 'pdf',
            'file_size' => 10,
            'verification_status' => 'uploaded',
            'uploaded_by' => $this->sekretaris->id,
        ]);

        $uri = "/internal/lpj-documents/{$document->id}/download";

        $this->getJson($uri)->assertUnauthorized();

        $this->actingAs($this->ketua)->get($uri)->assertOk();

        $response = $this->actingAs($this->sekretaris)->get($uri)->assertOk();
        $disposition = (string) $response->headers->get('content-disposition');

        $this->assertStringContainsString('evil.pdf', $disposition);
        $this->assertStringNotContainsString('../', $disposition);
    }

    public function test_finance_attachment_download_uses_private_storage_path(): void
    {
        Storage::fake('local');

        $category = FinancialCategory::create(['name' => 'Dana QA', 'type' => 'income']);
        $transaction = FinancialTransaction::create([
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 100000,
            'transaction_date' => '2026-01-01',
            'description' => 'Transaksi QA',
            'created_by' => $this->sekretaris->id,
        ]);
        Storage::disk('local')->put('finance/attachments/aman.pdf', 'isi lampiran');

        $attachment = FinancialAttachment::create([
            'transaction_id' => $transaction->id,
            'original_filename' => '../../lampiran.pdf',
            'file_path' => 'finance/attachments/aman.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 10,
        ]);

        $this->actingAs($this->sekretaris);

        $this->getJson("/internal/finance/attachments/{$attachment->id}/download")->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=lampiran.pdf');

        $attachment->file_path = '../../../.env';
        $attachment->save();

        $this->getJson("/internal/finance/attachments/{$attachment->id}/download")->assertStatus(500);
    }
}
