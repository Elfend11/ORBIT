<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Member;
use App\Models\Position;
use App\Models\Role;
use App\Models\Task;
use App\Models\WorkProgram;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OrganizationManagementTest extends TestCase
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
            'name' => 'Ketua',
            'email' => 'ketua.m6@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris',
            'email' => 'sekretaris.m6@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    public function test_guest_and_ketua_cannot_perform_write_operations(): void
    {
        $this->postJson('/internal/divisions', ['name' => 'IT'])->assertUnauthorized();

        $this->actingAs($this->ketua);
        $this->getJson('/internal/divisions')->assertOk();
        $this->postJson('/internal/divisions', ['name' => 'IT'])->assertForbidden();
        $this->postJson('/internal/members', [])->assertForbidden();
        $this->postJson('/internal/work-programs', [])->assertForbidden();
        $this->postJson('/internal/activities', [])->assertForbidden();
    }

    public function test_ketua_cannot_update_or_delete_existing_organization_resources(): void
    {
        $division = Division::create(['name' => 'Divisi RBAC']);
        $position = Position::create(['name' => 'Posisi RBAC', 'level' => 1]);
        $member = Member::create([
            'nim' => 'RBAC-001',
            'full_name' => 'Anggota RBAC',
            'generation' => 2026,
            'status' => 'active',
        ]);
        $programToDelete = WorkProgram::create([
            'title' => 'Program RBAC Hapus',
            'period_year' => 2026,
            'created_by' => $this->sekretaris->id,
        ]);
        $programWithTask = WorkProgram::create([
            'title' => 'Program RBAC Tugas',
            'period_year' => 2026,
            'created_by' => $this->sekretaris->id,
        ]);
        $task = Task::create([
            'work_program_id' => $programWithTask->id,
            'title' => 'Tugas RBAC',
            'status' => 'Belum Dikerjakan',
        ]);
        $activity = Activity::create([
            'title' => 'Kegiatan RBAC',
            'status' => 'planned',
        ]);
        $auditCount = AuditLog::count();

        $this->actingAs($this->ketua);

        $this->putJson("/internal/divisions/{$division->id}", ['name' => 'Divisi Diubah'])->assertForbidden();
        $this->deleteJson("/internal/divisions/{$division->id}")->assertForbidden();
        $this->putJson("/internal/positions/{$position->id}", ['name' => 'Posisi Diubah'])->assertForbidden();
        $this->deleteJson("/internal/positions/{$position->id}")->assertForbidden();
        $this->putJson("/internal/members/{$member->id}", ['full_name' => 'Nama Diubah'])->assertForbidden();
        $this->deleteJson("/internal/members/{$member->id}")->assertForbidden();
        $this->putJson("/internal/work-programs/{$programToDelete->id}", ['title' => 'Program Diubah'])->assertForbidden();
        $this->deleteJson("/internal/work-programs/{$programToDelete->id}")->assertForbidden();
        $this->postJson("/internal/work-programs/{$programWithTask->id}/adjust-progress", [
            'adjusted_progress_value' => 50,
            'reason' => 'Penyesuaian RBAC',
        ])->assertForbidden();
        $this->postJson("/internal/work-programs/{$programWithTask->id}/tasks", ['title' => 'Tugas Baru'])->assertForbidden();
        $this->putJson("/internal/tasks/{$task->id}", ['status' => 'Selesai'])->assertForbidden();
        $this->deleteJson("/internal/tasks/{$task->id}")->assertForbidden();
        $this->putJson("/internal/activities/{$activity->id}", ['title' => 'Kegiatan Diubah'])->assertForbidden();
        $this->deleteJson("/internal/activities/{$activity->id}")->assertForbidden();

        $this->assertDatabaseHas('divisions', ['id' => $division->id, 'name' => 'Divisi RBAC']);
        $this->assertDatabaseHas('positions', ['id' => $position->id, 'name' => 'Posisi RBAC']);
        $this->assertDatabaseHas('members', ['id' => $member->id, 'full_name' => 'Anggota RBAC']);
        $this->assertDatabaseHas('work_programs', ['id' => $programToDelete->id, 'title' => 'Program RBAC Hapus']);
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'status' => 'Belum Dikerjakan']);
        $this->assertDatabaseHas('activities', ['id' => $activity->id, 'title' => 'Kegiatan RBAC']);
        $this->assertDatabaseCount('audit_logs', $auditCount);
    }

    public function test_sekretaris_can_manage_divisions_positions_and_members_with_publication(): void
    {
        $this->actingAs($this->sekretaris);

        $divId = $this->postJson('/internal/divisions', ['name' => 'Riset & Teknologi'])->assertCreated()->json('data.id');
        $posId = $this->postJson('/internal/positions', ['name' => 'Koordinator', 'level' => 2])->assertCreated()->json('data.id');

        $memberRes = $this->postJson('/internal/members', [
            'nim' => '20260001',
            'full_name' => 'Budi Santoso',
            'phone' => '08123456789',
            'generation' => 2025,
            'division_id' => $divId,
            'position_id' => $posId,
            'full_bio' => 'Bio rahasia',
            'is_published' => true,
            'public_bio' => 'Bio publik',
        ])->assertCreated();

        $memberId = $memberRes->json('data.id');

        $this->assertDatabaseHas('member_publications', [
            'member_id' => $memberId,
            'is_published' => true,
        ]);

        // Public endpoint hanya menampilkan data publik tanpa NIM/phone/full_bio
        $this->getJson('/public/members')
            ->assertOk()
            ->assertJsonPath('data.0.full_name', 'Budi Santoso')
            ->assertJsonMissing(['nim' => '20260001'])
            ->assertJsonMissing(['phone' => '08123456789']);

        // Divisi yang masih memiliki anggota tidak boleh dihapus
        $this->deleteJson("/internal/divisions/{$divId}")->assertStatus(422);
    }

    public function test_sekretaris_can_update_and_delete_core_organization_resources(): void
    {
        $this->actingAs($this->sekretaris);

        $divisionId = $this->postJson('/internal/divisions', ['name' => 'Divisi CRUD'])
            ->assertCreated()->json('data.id');
        $positionId = $this->postJson('/internal/positions', ['name' => 'Posisi CRUD', 'level' => 1])
            ->assertCreated()->json('data.id');
        $memberId = $this->postJson('/internal/members', [
            'nim' => 'CRUD-001',
            'full_name' => 'Anggota CRUD',
            'generation' => 2026,
            'division_id' => $divisionId,
            'position_id' => $positionId,
        ])->assertCreated()->json('data.id');

        $this->putJson("/internal/divisions/{$divisionId}", ['name' => 'Divisi CRUD Revisi'])
            ->assertOk()->assertJsonPath('data.name', 'Divisi CRUD Revisi');
        $this->putJson("/internal/positions/{$positionId}", ['name' => 'Posisi CRUD Revisi', 'level' => 2])
            ->assertOk()->assertJsonPath('data.name', 'Posisi CRUD Revisi');
        $this->putJson("/internal/members/{$memberId}", [
            'full_name' => 'Anggota CRUD Revisi',
            'is_published' => true,
            'public_bio' => 'Bio publik',
        ])->assertOk()->assertJsonPath('data.full_name', 'Anggota CRUD Revisi');

        $this->assertDatabaseHas('audit_logs', ['action' => 'update', 'module' => 'divisions', 'target_id' => $divisionId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'update', 'module' => 'positions', 'target_id' => $positionId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'update', 'module' => 'members', 'target_id' => $memberId]);

        $this->deleteJson("/internal/members/{$memberId}")->assertOk();
        $this->deleteJson("/internal/divisions/{$divisionId}")->assertOk();
        $this->deleteJson("/internal/positions/{$positionId}")->assertOk();

        $programDivisionId = $this->postJson('/internal/divisions', ['name' => 'Divisi Program CRUD'])
            ->assertCreated()->json('data.id');

        $programId = $this->postJson('/internal/work-programs', [
            'title' => 'Program CRUD',
            'division_id' => $programDivisionId,
            'period_year' => 2026,
        ])->assertCreated()->json('data.id');
        $this->putJson("/internal/work-programs/{$programId}", ['title' => 'Program CRUD Revisi'])
            ->assertOk()->assertJsonPath('data.title', 'Program CRUD Revisi');
        $this->deleteJson("/internal/work-programs/{$programId}")->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'update', 'module' => 'work_programs', 'target_id' => $programId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'delete', 'module' => 'work_programs', 'target_id' => $programId]);

        $taskProgramId = $this->postJson('/internal/work-programs', [
            'title' => 'Program Tugas CRUD',
            'division_id' => $programDivisionId,
            'period_year' => 2026,
        ])->assertCreated()->json('data.id');
        $this->postJson("/internal/work-programs/{$taskProgramId}/tasks", [
            'title' => 'Tugas CRUD',
            'status' => 'Done',
        ])->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->postJson("/internal/work-programs/{$taskProgramId}/tasks", [
            'title' => 'Tugas Langsung Selesai',
            'status' => 'Selesai',
        ])->assertStatus(422)->assertJsonValidationErrors(['status']);
        $taskId = $this->postJson("/internal/work-programs/{$taskProgramId}/tasks", [
            'title' => 'Tugas CRUD',
            'status' => 'Belum Dikerjakan',
        ])->assertCreated()->json('data.id');
        $this->putJson("/internal/tasks/{$taskId}", [
            'status' => 'Selesai',
        ])->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->putJson("/internal/tasks/{$taskId}", [
            'status' => 'Menunggu Verifikasi',
        ])->assertOk()->assertJsonPath('data.status', 'Menunggu Verifikasi');
        $this->postJson("/internal/tasks/{$taskId}/verify")
            ->assertOk()->assertJsonPath('data.status', 'Selesai');
        $this->assertDatabaseHas('tasks', [
            'id' => $taskId,
            'status' => 'Selesai',
            'verified_by' => $this->sekretaris->id,
        ]);
        $this->assertDatabaseHas('work_programs', ['id' => $taskProgramId, 'auto_progress' => 100]);
        $this->deleteJson("/internal/tasks/{$taskId}")->assertOk();
        $this->assertDatabaseHas('work_programs', ['id' => $taskProgramId, 'auto_progress' => 0]);
        $this->deleteJson("/internal/work-programs/{$taskProgramId}")->assertOk();

        $activityId = $this->postJson('/internal/activities', [
            'title' => 'Kegiatan CRUD',
            'schedules' => [
                ['start_datetime' => '2026-12-20 09:00:00', 'location' => 'Aula'],
            ],
        ])->assertCreated()->json('data.id');
        $this->putJson("/internal/activities/{$activityId}", [
            'title' => 'Kegiatan CRUD Revisi',
            'schedules' => [
                ['start_datetime' => '2026-12-21 10:00:00', 'location' => 'Ruang Rapat'],
            ],
        ])->assertOk()->assertJsonPath('data.title', 'Kegiatan CRUD Revisi');
        $this->assertDatabaseHas('audit_logs', ['action' => 'update', 'module' => 'activities', 'target_id' => $activityId]);
        $this->deleteJson("/internal/activities/{$activityId}")->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'delete', 'module' => 'activities', 'target_id' => $activityId]);
    }

    public function test_work_program_tasks_auto_progress_and_manual_adjustment_with_audit_log(): void
    {
        $this->actingAs($this->sekretaris);

        $memberId = $this->postJson('/internal/members', [
            'nim' => '20260002',
            'full_name' => 'Siti Aminah',
            'generation' => 2025,
        ])->assertCreated()->json('data.id');

        $divisionId = $this->postJson('/internal/divisions', [
            'name' => 'Divisi Pelatihan',
        ])->assertCreated()->json('data.id');

        $prokerId = $this->postJson('/internal/work-programs', [
            'title' => 'Pelatihan Laravel',
            'division_id' => $divisionId,
            'period_year' => 2026,
        ])->assertCreated()->json('data.id');

        $task1Id = $this->postJson("/internal/work-programs/{$prokerId}/tasks", [
            'title' => 'Siapkan Materi',
            'status' => 'Belum Dikerjakan',
            'member_ids' => [$memberId],
        ])->assertCreated()->json('data.id');

        $task2Id = $this->postJson("/internal/work-programs/{$prokerId}/tasks", [
            'title' => 'Booking Ruangan',
            'status' => 'Menunggu Verifikasi',
        ])->assertCreated()->json('data.id');

        $this->postJson("/internal/tasks/{$task2Id}/verify")
            ->assertOk()->assertJsonPath('data.status', 'Selesai');

        $this->getJson("/internal/work-programs/{$prokerId}")
            ->assertOk()
            ->assertJsonPath('data.auto_progress', '50.00')
            ->assertJsonPath('data.final_progress', '50.00');

        $this->putJson("/internal/tasks/{$task1Id}", ['status' => 'Selesai'])
            ->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->putJson("/internal/tasks/{$task1Id}", ['status' => 'Menunggu Verifikasi'])->assertOk();
        $this->postJson("/internal/tasks/{$task1Id}/verify")->assertOk();

        $this->getJson("/internal/work-programs/{$prokerId}")
            ->assertOk()
            ->assertJsonPath('data.auto_progress', '100.00');

        // Alasan wajib saat adjust progress
        $this->postJson("/internal/work-programs/{$prokerId}/adjust-progress", [
            'adjusted_progress_value' => 90,
        ])->assertStatus(422)->assertJsonValidationErrors(['reason']);

        $this->postJson("/internal/work-programs/{$prokerId}/adjust-progress", [
            'adjusted_progress_value' => 90,
            'reason' => 'Menunggu dokumentasi akhir panitia',
        ])->assertOk()
            ->assertJsonPath('work_program.final_progress', '90.00');

        $this->assertDatabaseHas('progress_adjustments', [
            'work_program_id' => $prokerId,
            'adjusted_progress_value' => 90.00,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'adjust_progress',
            'module' => 'work_programs',
            'target_id' => $prokerId,
        ]);
    }

    public function test_sekretaris_can_manage_activities_schedules_and_responsibles(): void
    {
        $this->actingAs($this->sekretaris);

        $memberId = $this->postJson('/internal/members', [
            'nim' => '20260003',
            'full_name' => 'Andi Wijaya',
            'generation' => 2025,
        ])->assertCreated()->json('data.id');

        $activityRes = $this->postJson('/internal/activities', [
            'title' => 'Seminar Teknologi',
            'is_public' => true,
            'schedules' => [
                [
                    'start_datetime' => '2026-12-20 09:00:00',
                    'end_datetime' => '2026-12-20 12:00:00',
                    'location' => 'Aula Utama',
                ],
            ],
            'responsible_ids' => [$memberId],
        ])->assertCreated();

        $this->assertCount(1, $activityRes->json('data.schedules'));
        $this->assertCount(1, $activityRes->json('data.responsibles'));

        // Public activities endpoint menampilkan kegiatan ini
        $this->getJson('/public/activities')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Seminar Teknologi');
    }
}
