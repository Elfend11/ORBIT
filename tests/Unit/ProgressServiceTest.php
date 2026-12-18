<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\Role;
use App\Models\Task;
use App\Models\WorkProgram;
use App\Services\ProgressService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProgressServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProgressService $service;
    private Admin $admin;
    private WorkProgram $workProgram;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->service = $this->app->make(ProgressService::class);
        $this->admin = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris',
            'email' => 'progress.unit@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $this->workProgram = WorkProgram::create([
            'title' => 'Program Unit',
            'period_year' => 2026,
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_recalculate_returns_zero_when_work_program_has_no_tasks(): void
    {
        $result = $this->service->recalculate($this->workProgram);

        $this->assertSame(0.0, (float) $result->auto_progress);
        $this->assertSame(0.0, (float) $result->final_progress);
        $this->assertSame(0, $this->workProgram->tasks()->count());
    }

    public function test_recalculate_uses_completed_divided_by_total_formula(): void
    {
        foreach (['Belum Dikerjakan', 'Sedang Dikerjakan', 'Selesai', 'Selesai'] as $status) {
            Task::create([
                'work_program_id' => $this->workProgram->id,
                'title' => 'Tugas ' . $status,
                'status' => $status,
                'created_by' => $this->admin->id,
            ]);
        }

        $result = $this->service->recalculate($this->workProgram);

        $this->assertSame(50.0, (float) $result->auto_progress);
        $this->assertSame(50.0, (float) $result->final_progress);
    }

    public function test_manual_adjustment_is_recorded_and_preserved_on_recalculation(): void
    {
        Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Selesai',
            'status' => 'Selesai',
            'created_by' => $this->admin->id,
        ]);
        $this->service->recalculate($this->workProgram);

        $adjustment = $this->service->adjustManually($this->workProgram, 85.0, 'Faktor external tidak terdokumentasi', $this->admin);

        $this->assertSame(100.0, (float) $adjustment->auto_progress_value);
        $this->assertSame(85.0, (float) $adjustment->adjusted_progress_value);
        $this->assertSame($this->admin->id, $adjustment->adjusted_by);
        $this->assertSame(85.0, (float) $this->workProgram->fresh()->final_progress);

        Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Baru',
            'status' => 'Belum Dikerjakan',
            'created_by' => $this->admin->id,
        ]);
        $result = $this->service->recalculate($this->workProgram->fresh());

        $this->assertSame(50.0, (float) $result->auto_progress);
        $this->assertSame(85.0, (float) $result->final_progress);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'adjust_progress',
            'module' => 'work_programs',
            'target_id' => $this->workProgram->id,
        ]);
    }

    public function test_progress_adjustment_history_is_append_only_per_adjustment(): void
    {
        $this->service->recalculate($this->workProgram);

        $this->service->adjustManually($this->workProgram, 20.0, 'Penyesuaian pertama', $this->admin);
        $this->service->adjustManually($this->workProgram->fresh(), 35.0, 'Penyesuaian kedua', $this->admin);

        $this->assertSame(2, $this->workProgram->progressAdjustments()->count());
        $this->assertSame(35.0, (float) $this->workProgram->fresh()->final_progress);
        $this->assertSame(2, \App\Models\AuditLog::where('action', 'adjust_progress')
            ->where('target_id', $this->workProgram->id)->count());
    }
}
