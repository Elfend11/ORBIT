<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Division;
use App\Models\Role;
use App\Models\Task;
use App\Models\WorkProgram;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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
}
