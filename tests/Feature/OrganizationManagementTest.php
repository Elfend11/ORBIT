<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Role;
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

    public function test_work_program_tasks_auto_progress_and_manual_adjustment_with_audit_log(): void
    {
        $this->actingAs($this->sekretaris);

        $memberId = $this->postJson('/internal/members', [
            'nim' => '20260002',
            'full_name' => 'Siti Aminah',
            'generation' => 2025,
        ])->assertCreated()->json('data.id');

        $prokerId = $this->postJson('/internal/work-programs', [
            'title' => 'Pelatihan Laravel',
            'period_year' => 2026,
        ])->assertCreated()->json('data.id');

        $task1Id = $this->postJson("/internal/work-programs/{$prokerId}/tasks", [
            'title' => 'Siapkan Materi',
            'status' => 'Belum Dikerjakan',
            'member_ids' => [$memberId],
        ])->assertCreated()->json('data.id');

        $this->postJson("/internal/work-programs/{$prokerId}/tasks", [
            'title' => 'Booking Ruangan',
            'status' => 'Selesai',
        ])->assertCreated();

        $this->getJson("/internal/work-programs/{$prokerId}")
            ->assertOk()
            ->assertJsonPath('data.auto_progress', '50.00')
            ->assertJsonPath('data.final_progress', '50.00');

        $this->putJson("/internal/tasks/{$task1Id}", ['status' => 'Selesai'])->assertOk();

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
