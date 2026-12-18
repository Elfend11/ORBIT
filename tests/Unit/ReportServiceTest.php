<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\FinancialTransaction;
use App\Models\Role;
use App\Services\ReportService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ReportServiceTest extends TestCase
{
    use RefreshDatabase;

    private ReportService $service;
    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $this->service = $this->app->make(ReportService::class);
        $this->admin = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris',
            'email' => 'report.unit@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    public function test_generate_archives_private_file_and_does_not_mutate_finance(): void
    {
        $before = FinancialTransaction::count();

        $report = $this->service->generate([
            'title' => 'Laporan Unit',
            'report_type' => 'organization_summary',
            'sources' => ['evaluations', 'finance'],
        ], $this->admin);

        $this->assertStringStartsWith('reports/', $report->file_path);
        Storage::disk('local')->assertExists($report->file_path);
        $payload = json_decode(Storage::disk('local')->get($report->file_path), true);
        $this->assertSame([], $payload['data']['evaluations']);
        $this->assertSame(0.0, (float) $payload['data']['finance']['balance']);
        $this->assertSame('Laporan Unit', $payload['meta']['title']);
        $this->assertSame($before, FinancialTransaction::count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'generate_report',
            'module' => 'reports',
            'target_id' => $report->id,
        ]);
    }

    public function test_download_path_rejects_traversal_and_delete_removes_archive(): void
    {
        $report = $this->service->generate([
            'title' => 'Laporan Hapus',
            'report_type' => 'work_program_report',
            'sources' => ['work_programs'],
        ], $this->admin);

        $path = $report->file_path;
        $this->assertStringEndsWith('.json', $this->service->downloadPath($report));

        $this->service->delete($report, $this->admin);
        Storage::disk('local')->assertMissing($path);

        $report->file_path = '../../../.env';
        $report->save();

        $this->expectException(RuntimeException::class);
        $this->service->downloadPath($report->fresh());
    }
}
