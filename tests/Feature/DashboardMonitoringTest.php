<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\Member;
use App\Models\Role;
use App\Models\Task;
use App\Models\WorkProgram;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private Admin $ketua;
    private Admin $sekretaris;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $ketuaRole = Role::where('name', 'ketua')->firstOrFail();
        $sekretarisRole = Role::where('name', 'sekretaris')->firstOrFail();

        $this->ketua = Admin::create([
            'role_id' => $ketuaRole->id,
            'name' => 'Ketua',
            'email' => 'ketua.dash@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => $sekretarisRole->id,
            'name' => 'Sekretaris',
            'email' => 'sekretaris.dash@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    public function test_guest_cannot_access_dashboard_summary(): void
    {
        $this->getJson('/internal/dashboard/summary')->assertUnauthorized();
    }

    public function test_dashboard_handles_empty_database_without_division_by_zero(): void
    {
        $this->actingAs($this->ketua);

        $this->getJson('/internal/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.members.total', 0)
            ->assertJsonPath('data.tasks.total', 0)
            ->assertJsonPath('data.tasks.progress_percentage', 0)
            ->assertJsonPath('data.finance.balance', 0);
    }

    public function test_ketua_and_sekretaris_receive_accurate_statistics_without_sensitive_member_data(): void
    {
        Member::create([
            'nim' => '99887766',
            'full_name' => 'Anggota Satu',
            'phone' => '08111111111',
            'generation' => 2024,
            'status' => 'active',
        ]);

        $proker = WorkProgram::create([
            'title' => 'Proker A',
            'period_year' => 2026,
            'status' => 'ongoing',
            'created_by' => $this->sekretaris->id,
        ]);

        Task::create(['work_program_id' => $proker->id, 'title' => 'T1', 'status' => 'Selesai']);
        Task::create(['work_program_id' => $proker->id, 'title' => 'T2', 'status' => 'Sedang Dikerjakan']);
        Task::create(['work_program_id' => $proker->id, 'title' => 'T3', 'status' => 'Menunggu Verifikasi']);
        Task::create(['work_program_id' => $proker->id, 'title' => 'T4', 'status' => 'Belum Dikerjakan']);

        Activity::create(['work_program_id' => $proker->id, 'title' => 'Kegiatan 1', 'status' => 'planned']);

        $catIn = FinancialCategory::create(['name' => 'Kas', 'type' => 'income']);
        $catOut = FinancialCategory::create(['name' => 'Operasional', 'type' => 'expense']);

        FinancialTransaction::create([
            'category_id' => $catIn->id,
            'type' => 'income',
            'amount' => 1000000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Pemasukan awal',
            'created_by' => $this->sekretaris->id,
        ]);
        FinancialTransaction::create([
            'category_id' => $catOut->id,
            'type' => 'expense',
            'amount' => 250000,
            'transaction_date' => now()->toDateString(),
            'description' => 'Pengeluaran awal',
            'created_by' => $this->sekretaris->id,
        ]);

        foreach ([$this->ketua, $this->sekretaris] as $admin) {
            $this->actingAs($admin);

            $response = $this->getJson('/internal/dashboard/summary');

            $response->assertOk()
                ->assertJsonPath('data.members.active', 1)
                ->assertJsonPath('data.work_programs.total', 1)
                ->assertJsonPath('data.tasks.total', 4)
                ->assertJsonPath('data.tasks.completed', 1)
                ->assertJsonPath('data.tasks.progress_percentage', 25)
                ->assertJsonPath('data.tasks.by_status.Selesai', 1)
                ->assertJsonPath('data.activities.total', 1)
                ->assertJsonPath('data.finance.total_income', 1000000)
                ->assertJsonPath('data.finance.total_expense', 250000)
                ->assertJsonPath('data.finance.balance', 750000)
                ->assertJsonMissing(['nim' => '99887766'])
                ->assertJsonMissing(['phone' => '08111111111']);
        }
    }

    public function test_dashboard_monitoring_endpoint_does_not_allow_write_methods(): void
    {
        $this->actingAs($this->sekretaris);

        $this->postJson('/internal/dashboard/summary', [])->assertMethodNotAllowed();
        $this->putJson('/internal/dashboard/summary', [])->assertMethodNotAllowed();
        $this->deleteJson('/internal/dashboard/summary')->assertMethodNotAllowed();
    }
}
