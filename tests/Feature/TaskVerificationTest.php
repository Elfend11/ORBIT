<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Role;
use App\Models\Task;
use App\Models\WorkProgram;
use App\Services\AuditLogService;
use App\Services\TaskService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class TaskVerificationTest extends TestCase
{
    use RefreshDatabase;

    private Admin $ketua;
    private Admin $sekretaris;
    private WorkProgram $workProgram;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->ketua = Admin::create([
            'role_id' => Role::where('name', 'ketua')->firstOrFail()->id,
            'name' => 'Ketua Verifikasi',
            'email' => 'ketua-verifikasi@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris Verifikasi',
            'email' => 'sekretaris-verifikasi@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $division = Division::create(['name' => 'Divisi Verifikasi']);

        $this->workProgram = WorkProgram::create([
            'title' => 'Program Verifikasi Tugas',
            'division_id' => $division->id,
            'period_year' => 2026,
            'created_by' => $this->sekretaris->id,
        ]);
    }

    public function test_direct_creation_or_update_to_selesai_is_rejected(): void
    {
        $this->actingAs($this->sekretaris);

        $this->postJson("/internal/work-programs/{$this->workProgram->id}/tasks", [
            'title' => 'Tugas Langsung Selesai',
            'status' => 'Selesai',
        ])->assertStatus(422)->assertJsonValidationErrors(['status']);

        $taskId = $this->postJson("/internal/work-programs/{$this->workProgram->id}/tasks", [
            'title' => 'Tugas Normal',
        ])->assertCreated()->json('data.id');

        $this->putJson("/internal/tasks/{$taskId}", [
            'status' => 'Selesai',
        ])->assertStatus(422)->assertJsonValidationErrors(['status']);

        $this->assertDatabaseHas('tasks', [
            'id' => $taskId,
            'status' => 'Belum Dikerjakan',
            'verified_at' => null,
            'verified_by' => null,
        ]);
    }

    public function test_verify_requires_menunggu_verifikasi_and_records_audit_metadata(): void
    {
        $this->actingAs($this->sekretaris);

        $taskId = $this->postJson("/internal/work-programs/{$this->workProgram->id}/tasks", [
            'title' => 'Tugas Menunggu Verifikasi',
            'status' => 'Menunggu Verifikasi',
        ])->assertCreated()->json('data.id');

        $otherTaskId = $this->postJson("/internal/work-programs/{$this->workProgram->id}/tasks", [
            'title' => 'Tugas Belum Selesai',
            'status' => 'Belum Dikerjakan',
        ])->assertCreated()->json('data.id');

        $this->assertDatabaseHas('work_programs', [
            'id' => $this->workProgram->id,
            'auto_progress' => 0,
        ]);

        $this->postJson("/internal/tasks/{$otherTaskId}/verify")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tugas hanya dapat diverifikasi dari status Menunggu Verifikasi.');

        $this->assertDatabaseHas('tasks', [
            'id' => $otherTaskId,
            'status' => 'Belum Dikerjakan',
        ]);

        $response = $this->postJson("/internal/tasks/{$taskId}/verify")
            ->assertOk()
            ->assertJsonPath('data.status', 'Selesai')
            ->assertJsonPath('data.verified_by', $this->sekretaris->id);

        $this->assertNotNull($response->json('data.verified_at'));

        $this->assertDatabaseHas('tasks', [
            'id' => $taskId,
            'status' => 'Selesai',
            'verified_by' => $this->sekretaris->id,
        ]);

        $this->assertDatabaseHas('work_programs', [
            'id' => $this->workProgram->id,
            'auto_progress' => 50,
            'final_progress' => 50,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $this->sekretaris->id,
            'action' => 'verify',
            'module' => 'tasks',
            'target_id' => $taskId,
        ]);

        $this->postJson("/internal/tasks/{$taskId}/verify")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tugas hanya dapat diverifikasi dari status Menunggu Verifikasi.');

        $this->assertDatabaseCount('audit_logs', 3);
    }

    public function test_ketua_cannot_verify_task_and_status_unchanged(): void
    {
        $task = Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Verifikasi Ketua',
            'status' => 'Menunggu Verifikasi',
        ]);

        $this->actingAs($this->ketua);

        $this->postJson("/internal/tasks/{$task->id}/verify")->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'Menunggu Verifikasi',
            'verified_at' => null,
            'verified_by' => null,
        ]);

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'verify',
            'module' => 'tasks',
            'target_id' => $task->id,
        ]);
    }

    public function test_moving_away_from_selesai_clears_verification_metadata(): void
    {
        $task = Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Terverifikasi',
            'status' => 'Selesai',
            'verified_at' => now(),
            'verified_by' => $this->sekretaris->id,
        ]);

        $this->actingAs($this->sekretaris);

        $this->putJson("/internal/tasks/{$task->id}", [
            'status' => 'Sedang Dikerjakan',
        ])->assertOk()->assertJsonPath('data.status', 'Sedang Dikerjakan');

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'Sedang Dikerjakan',
            'verified_at' => null,
            'verified_by' => null,
        ]);

        $this->assertDatabaseHas('work_programs', [
            'id' => $this->workProgram->id,
            'auto_progress' => 0,
        ]);
    }

    public function test_verify_rejects_stale_task_instance_after_concurrent_status_change(): void
    {
        $task = Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Konflik Status',
            'status' => 'Menunggu Verifikasi',
        ]);
        $stale = Task::query()->findOrFail($task->id);

        Task::query()->whereKey($task->id)->update(['status' => 'Sedang Dikerjakan']);

        try {
            $this->app->make(TaskService::class)->verify($stale, $this->sekretaris);
            $this->fail('Verification must reject a stale task status.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Tugas hanya dapat diverifikasi dari status Menunggu Verifikasi.', $exception->getMessage());
        }

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'Sedang Dikerjakan',
            'verified_at' => null,
            'verified_by' => null,
        ]);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_verify_is_idempotent_and_rejects_second_verification_from_stale_instance(): void
    {
        $task = Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Verifikasi Ganda',
            'status' => 'Menunggu Verifikasi',
        ]);
        $stale = Task::query()->findOrFail($task->id);
        $service = $this->app->make(TaskService::class);

        $verified = $service->verify($stale, $this->sekretaris);
        $this->assertSame('Selesai', $verified->status);
        $this->assertSame('Menunggu Verifikasi', $stale->status);

        try {
            $service->verify($stale, $this->sekretaris);
            $this->fail('Second verification must be rejected after the status became Selesai.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Tugas hanya dapat diverifikasi dari status Menunggu Verifikasi.', $exception->getMessage());
        }

        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'Selesai',
            'verified_by' => $this->sekretaris->id,
        ]);
    }

    public function test_sekretaris_can_reject_task_with_reason_and_reset_status(): void
    {
        $task = Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Menunggu Ditolak',
            'status' => 'Menunggu Verifikasi',
            'verified_at' => now(),
            'verified_by' => $this->sekretaris->id,
        ]);

        $this->actingAs($this->sekretaris);

        $response = $this->postJson("/internal/tasks/{$task->id}/reject", [
            'reason' => 'Lampiran evidence belum lengkap',
        ])->assertOk()
            ->assertJsonPath('message', 'Tugas berhasil ditolak dan dikembalikan ke status Sedang Dikerjakan.')
            ->assertJsonPath('data.status', 'Sedang Dikerjakan')
            ->assertJsonPath('data.verified_at', null)
            ->assertJsonPath('data.verified_by', null);

        $this->assertNotNull($response->json('data.id'));

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'Sedang Dikerjakan',
            'verified_at' => null,
            'verified_by' => null,
        ]);

        $audit = AuditLog::where('module', 'tasks')
            ->where('action', 'reject')
            ->where('target_id', $task->id)
            ->firstOrFail();

        $this->assertSame($this->sekretaris->id, $audit->admin_id);
        $this->assertSame('Menunggu Verifikasi', $audit->old_values['status'] ?? null);
        $this->assertSame('Sedang Dikerjakan', $audit->new_values['status'] ?? null);
        $this->assertSame('Lampiran evidence belum lengkap', $audit->new_values['rejection_reason'] ?? null);
    }

    public function test_reject_requires_non_blank_reason_and_max_length(): void
    {
        $task = Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Alasan Wajib',
            'status' => 'Menunggu Verifikasi',
        ]);

        $this->actingAs($this->sekretaris);

        $this->postJson("/internal/tasks/{$task->id}/reject", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reason']);

        $this->postJson("/internal/tasks/{$task->id}/reject", [
            'reason' => '   ',
        ])->assertStatus(422)->assertJsonValidationErrors(['reason']);

        $this->postJson("/internal/tasks/{$task->id}/reject", [
            'reason' => str_repeat('a', 1001),
        ])->assertStatus(422)->assertJsonValidationErrors(['reason']);

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'Menunggu Verifikasi',
        ]);
        $this->assertDatabaseCount('audit_logs', 0);

        $service = $this->app->make(TaskService::class);
        try {
            $service->reject($task, "  \t\n ", $this->sekretaris);
            $this->fail('Service must reject a blank reason even when request validation is bypassed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Alasan penolakan wajib diisi.', $exception->getMessage());
        }
    }

    public function test_guest_and_ketua_cannot_reject_task(): void
    {
        $task = Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Tolak Tidak Berwenang',
            'status' => 'Menunggu Verifikasi',
        ]);

        $this->postJson("/internal/tasks/{$task->id}/reject", [
            'reason' => 'Tidak berwenang',
        ])->assertUnauthorized();

        $this->actingAs($this->ketua);
        $this->postJson("/internal/tasks/{$task->id}/reject", [
            'reason' => 'Ketua mencoba menolak',
        ])->assertForbidden();

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'Menunggu Verifikasi',
            'verified_at' => null,
            'verified_by' => null,
        ]);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_reject_rejects_invalid_task_statuses_including_selesai(): void
    {
        $this->actingAs($this->sekretaris);

        $statuses = ['Belum Dikerjakan', 'Sedang Dikerjakan', 'Selesai'];

        foreach ($statuses as $index => $status) {
            $task = Task::create([
                'work_program_id' => $this->workProgram->id,
                'title' => 'Tugas Tidak Valid ' . $index,
                'status' => $status,
                'verified_at' => $status === 'Selesai' ? now() : null,
                'verified_by' => $status === 'Selesai' ? $this->sekretaris->id : null,
            ]);

            $this->postJson("/internal/tasks/{$task->id}/reject", [
                'reason' => 'Status tidak valid',
            ])->assertStatus(422)
                ->assertJsonPath('message', 'Tugas hanya dapat ditolak dari status Menunggu Verifikasi.');

            $this->assertDatabaseHas('tasks', [
                'id' => $task->id,
                'status' => $status,
                'verified_by' => $status === 'Selesai' ? $this->sekretaris->id : null,
            ]);
        }

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_rejected_task_cannot_be_verified_until_resubmitted_and_then_can_be_verified(): void
    {
        $task = Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Perbaikan Setelah Ditolak',
            'status' => 'Menunggu Verifikasi',
        ]);

        $this->actingAs($this->sekretaris);

        $this->postJson("/internal/tasks/{$task->id}/reject", [
            'reason' => 'Perlu perbaikan laporan',
        ])->assertOk();

        $this->postJson("/internal/tasks/{$task->id}/verify")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tugas hanya dapat diverifikasi dari status Menunggu Verifikasi.');

        $this->putJson("/internal/tasks/{$task->id}", [
            'title' => 'Tugas Perbaikan Setelah Ditolak (Revisi)',
            'status' => 'Menunggu Verifikasi',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Menunggu Verifikasi');

        $verified = $this->postJson("/internal/tasks/{$task->id}/verify")
            ->assertOk()
            ->assertJsonPath('data.status', 'Selesai')
            ->assertJsonPath('data.verified_by', $this->sekretaris->id);

        $this->assertNotNull($verified->json('data.verified_at'));

        $actions = AuditLog::where('module', 'tasks')
            ->where('target_id', $task->id)
            ->orderBy('id')
            ->pluck('action')
            ->all();

        $this->assertSame(['reject', 'update', 'verify'], $actions);
    }

    public function test_repeated_rejections_keep_traceable_consistent_audit_history(): void
    {
        $task = Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Dua Kali Ditolak',
            'status' => 'Menunggu Verifikasi',
        ]);

        $this->actingAs($this->sekretaris);

        $this->postJson("/internal/tasks/{$task->id}/reject", [
            'reason' => 'Alasan penolakan pertama',
        ])->assertOk();

        $this->putJson("/internal/tasks/{$task->id}", [
            'status' => 'Menunggu Verifikasi',
        ])->assertOk();

        $this->postJson("/internal/tasks/{$task->id}/reject", [
            'reason' => 'Alasan penolakan kedua',
        ])->assertOk();

        $this->putJson("/internal/tasks/{$task->id}", [
            'status' => 'Menunggu Verifikasi',
        ])->assertOk();

        $this->postJson("/internal/tasks/{$task->id}/verify")->assertOk();

        $rejections = AuditLog::where('module', 'tasks')
            ->where('action', 'reject')
            ->where('target_id', $task->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $rejections);
        $this->assertSame(
            ['Alasan penolakan pertama', 'Alasan penolakan kedua'],
            $rejections->pluck('new_values')->map(fn ($values) => $values['rejection_reason'] ?? null)->all()
        );
        $this->assertSame(
            ['Menunggu Verifikasi', 'Menunggu Verifikasi'],
            $rejections->pluck('old_values')->map(fn ($values) => $values['status'] ?? null)->all()
        );
        $this->assertSame(
            ['Sedang Dikerjakan', 'Sedang Dikerjakan'],
            $rejections->pluck('new_values')->map(fn ($values) => $values['status'] ?? null)->all()
        );

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'Selesai',
            'verified_by' => $this->sekretaris->id,
        ]);
        $this->assertDatabaseCount('audit_logs', 5);
    }

    public function test_reject_rejects_stale_task_instance_after_concurrent_status_change(): void
    {
        $task = Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Reject Stale',
            'status' => 'Menunggu Verifikasi',
        ]);
        $stale = Task::query()->findOrFail($task->id);

        Task::query()->whereKey($task->id)->update(['status' => 'Sedang Dikerjakan']);

        try {
            $this->app->make(TaskService::class)->reject($stale, 'Alasan stale', $this->sekretaris);
            $this->fail('Rejection must reject a stale task status.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Tugas hanya dapat ditolak dari status Menunggu Verifikasi.', $exception->getMessage());
        }

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'Sedang Dikerjakan',
            'verified_at' => null,
            'verified_by' => null,
        ]);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_reject_rolls_back_status_change_when_audit_recording_fails(): void
    {
        $task = Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Reject Rollback',
            'status' => 'Menunggu Verifikasi',
        ]);

        $auditLogService = Mockery::mock(AuditLogService::class);
        $auditLogService->shouldReceive('record')
            ->once()
            ->andThrow(new RuntimeException('Audit log gagal disimpan.'));
        $this->app->instance(AuditLogService::class, $auditLogService);

        try {
            $this->app->make(TaskService::class)->reject($task, 'Alasan rollback', $this->sekretaris);
            $this->fail('Rejection must propagate audit recording failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Audit log gagal disimpan.', $exception->getMessage());
        }

        $this->assertDatabaseHas('tasks', [
            'id' => $task->id,
            'status' => 'Menunggu Verifikasi',
            'verified_at' => null,
            'verified_by' => null,
        ]);
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
