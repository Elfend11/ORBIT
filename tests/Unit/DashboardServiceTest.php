<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\Member;
use App\Models\Role;
use App\Models\Task;
use App\Models\WorkProgram;
use App\Services\DashboardService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardServiceTest extends TestCase
{
    use RefreshDatabase;

    private DashboardService $service;
    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->service = $this->app->make(DashboardService::class);
        $this->admin = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris',
            'email' => 'dashboard.unit@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    public function test_empty_database_returns_zero_summary(): void
    {
        $summary = $this->service->getSummary();

        $this->assertSame(0, $summary['members']['active']);
        $this->assertSame(0, $summary['members']['inactive']);
        $this->assertSame(0, $summary['work_programs']['total']);
        $this->assertSame(0.0, $summary['tasks']['progress_percentage']);
        $this->assertSame(0.0, $summary['finance']['balance']);
        $this->assertCount(0, $summary['recent_activities']);
    }

    public function test_summary_aggregates_members_tasks_finance_and_audit(): void
    {
        Member::create(['nim' => '1', 'full_name' => 'Aktif', 'generation' => 2024, 'status' => 'active']);
        Member::create(['nim' => '2', 'full_name' => 'Nonaktif', 'generation' => 2024, 'status' => 'inactive']);

        $program = WorkProgram::create([
            'title' => 'Program Dashboard',
            'period_year' => 2026,
            'created_by' => $this->admin->id,
        ]);
        foreach (['Selesai', 'Belum Dikerjakan'] as $status) {
            Task::create([
                'work_program_id' => $program->id,
                'title' => 'Tugas ' . $status,
                'status' => $status,
                'created_by' => $this->admin->id,
            ]);
        }

        $category = FinancialCategory::create(['name' => 'Dana', 'type' => 'income']);
        FinancialTransaction::create([
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 500000,
            'transaction_date' => '2026-12-01',
            'description' => 'Dana unit',
            'created_by' => $this->admin->id,
        ]);
        AuditLog::create([
            'admin_id' => $this->admin->id,
            'role_name' => 'sekretaris',
            'action' => 'create',
            'module' => 'members',
            'created_at' => now(),
        ]);

        $summary = $this->service->getSummary();

        $this->assertSame(1, $summary['members']['active']);
        $this->assertSame(1, $summary['members']['inactive']);
        $this->assertSame(2, $summary['members']['total']);
        $this->assertSame(1, $summary['work_programs']['total']);
        $this->assertSame(50.0, $summary['tasks']['progress_percentage']);
        $this->assertSame(500000.0, $summary['finance']['total_income']);
        $this->assertSame(500000.0, $summary['finance']['balance']);
        $this->assertCount(1, $summary['recent_activities']);
        $this->assertSame('create', $summary['recent_activities']->first()->action);
        $this->assertArrayNotHasKey('nim', $summary['members']);
    }
}
