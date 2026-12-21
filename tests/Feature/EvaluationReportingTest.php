<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\Evaluation;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\Report;
use App\Models\Role;
use App\Models\Task;
use App\Models\WorkProgram;
use App\Services\ReportExportService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIOFactory;
use Tests\TestCase;

class EvaluationReportingTest extends TestCase
{
    use RefreshDatabase;

    private Admin $ketua;
    private Admin $sekretaris;
    private WorkProgram $workProgram;
    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->ketua = Admin::create([
            'role_id' => Role::where('name', 'ketua')->firstOrFail()->id,
            'name' => 'Ketua',
            'email' => 'ketua.m10@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris',
            'email' => 'sekretaris.m10@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->workProgram = WorkProgram::create([
            'title' => 'Program Kerja Tahunan',
            'period_year' => 2026,
            'status' => 'ongoing',
            'created_by' => $this->sekretaris->id,
        ]);

        $this->activity = Activity::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Rapat Kerja Tahunan',
            'status' => 'completed',
            'is_public' => false,
        ]);
    }

    // ---------------- M10-01 EVALUATION ----------------

    public function test_sekretaris_can_create_and_view_evaluations(): void
    {
        $this->actingAs($this->sekretaris);

        $create = $this->postJson('/internal/evaluations', [
            'work_program_id' => $this->workProgram->id,
            'activity_id' => $this->activity->id,
            'results' => 'Kegiatan berjalan sesuai rencana.',
            'obstacles' => 'Waktu persiapan singkat.',
            'solutions' => 'Koordinasi lebih awal.',
            'recommendations' => 'Tambah waktu persiapan.',
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.results', 'Kegiatan berjalan sesuai rencana.')
            ->assertJsonPath('data.work_program.id', $this->workProgram->id)
            ->assertJsonPath('data.activity.id', $this->activity->id)
            ->assertJsonPath('data.creator.id', $this->sekretaris->id);

        $id = $create->json('data.id');

        $this->getJson('/internal/evaluations')->assertOk()->assertJsonPath('total', 1);
        $this->getJson("/internal/evaluations/{$id}")->assertOk()->assertJsonPath('data.id', $id);

        $this->assertDatabaseHas('evaluations', [
            'id' => $id,
            'created_by' => $this->sekretaris->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'create',
            'module' => 'evaluations',
            'target_id' => $id,
        ]);
    }

    public function test_evaluation_validation_requires_results_and_at_least_one_target(): void
    {
        $this->actingAs($this->sekretaris);

        $this->postJson('/internal/evaluations', ['results' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['results']);

        $this->postJson('/internal/evaluations', [
            'results' => 'Evaluasi tanpa target.',
        ])->assertStatus(422)->assertJsonValidationErrors(['work_program_id']);

        $this->postJson('/internal/evaluations', [
            'activity_id' => 99999,
            'results' => 'Target tidak ada.',
        ])->assertStatus(422)->assertJsonValidationErrors(['activity_id']);

        $this->assertDatabaseCount('evaluations', 0);
    }

    public function test_evaluation_filters_and_pagination(): void
    {
        $this->actingAs($this->sekretaris);

        $secondProgram = WorkProgram::create(['title' => 'Program Lain', 'period_year' => 2026, 'created_by' => $this->sekretaris->id]);
        $secondActivity = Activity::create(['title' => 'Kegiatan Lain', 'status' => 'planned', 'created_by' => $this->sekretaris->id]);

        foreach ([
            ['work_program_id' => $this->workProgram->id, 'results' => 'Evaluasi program satu'],
            ['activity_id' => $this->activity->id, 'results' => 'Evaluasi kegiatan satu'],
            ['work_program_id' => $secondProgram->id, 'results' => 'Evaluasi program dua'],
            ['activity_id' => $secondActivity->id, 'results' => 'Evaluasi kegiatan dua'],
        ] as $data) {
            $this->postJson('/internal/evaluations', $data)->assertCreated();
        }

        $this->getJson('/internal/evaluations')->assertOk()->assertJsonPath('total', 4);
        $this->getJson("/internal/evaluations?work_program_id={$this->workProgram->id}")->assertOk()->assertJsonPath('total', 1);
        $this->getJson("/internal/evaluations?activity_id={$this->activity->id}")->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/internal/evaluations?search=program dua')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/internal/evaluations?per_page=2')->assertOk()->assertJsonPath('per_page', 2)->assertJsonCount(2, 'data');
    }

    public function test_sekretaris_can_update_and_delete_evaluation_with_audit_log(): void
    {
        $this->actingAs($this->sekretaris);
        $evaluation = Evaluation::create([
            'work_program_id' => $this->workProgram->id,
            'results' => 'Hasil awal',
            'created_by' => $this->sekretaris->id,
        ]);

        $this->putJson("/internal/evaluations/{$evaluation->id}", [
            'results' => 'Hasil revisi',
            'recommendations' => 'Rekomendasi baru',
        ])->assertOk()
            ->assertJsonPath('data.results', 'Hasil revisi')
            ->assertJsonPath('data.recommendations', 'Rekomendasi baru');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'update',
            'module' => 'evaluations',
            'target_id' => $evaluation->id,
        ]);

        $this->deleteJson("/internal/evaluations/{$evaluation->id}")->assertOk();
        $this->assertDatabaseMissing('evaluations', ['id' => $evaluation->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete',
            'module' => 'evaluations',
            'target_id' => $evaluation->id,
        ]);
    }

    public function test_guest_and_ketua_evaluation_access_rules(): void
    {
        $evaluation = Evaluation::create([
            'work_program_id' => $this->workProgram->id,
            'results' => 'Hasil',
            'created_by' => $this->sekretaris->id,
        ]);

        $this->getJson('/internal/evaluations')->assertUnauthorized();

        $this->actingAs($this->ketua);
        $this->getJson('/internal/evaluations')->assertOk();
        $this->getJson("/internal/evaluations/{$evaluation->id}")->assertOk();
        $this->postJson('/internal/evaluations', [])->assertForbidden();
        $this->putJson("/internal/evaluations/{$evaluation->id}", [])->assertForbidden();
        $this->deleteJson("/internal/evaluations/{$evaluation->id}")->assertForbidden();
    }

    // ---------------- M10-02 REPORTING ----------------

    public function test_sekretaris_can_generate_report_from_actual_database_data(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        Task::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Tugas Selesai',
            'status' => 'Selesai',
            'created_by' => $this->sekretaris->id,
        ]);

        Evaluation::create([
            'work_program_id' => $this->workProgram->id,
            'activity_id' => $this->activity->id,
            'results' => 'Evaluasi nyata untuk laporan',
            'created_by' => $this->sekretaris->id,
        ]);

        $category = FinancialCategory::create(['name' => 'Dana Sponsor', 'type' => 'income']);
        FinancialTransaction::create([
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 750000,
            'transaction_date' => '2026-12-01',
            'description' => 'Sponsor',
            'created_by' => $this->sekretaris->id,
        ]);

        $transactionsBefore = FinancialTransaction::count();

        $response = $this->postJson('/internal/reports/generate', [
            'title' => 'Laporan Akhir Tahun 2026',
            'report_type' => 'organization_summary',
            'sources' => ['work_programs', 'activities', 'tasks', 'evaluations', 'finance'],
            'work_program_id' => $this->workProgram->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Laporan Akhir Tahun 2026')
            ->assertJsonPath('data.report_type', 'organization_summary')
            ->assertJsonPath('data.generator.id', $this->sekretaris->id);

        $report = Report::firstOrFail();
        Storage::disk('local')->assertExists($report->file_path);
        $this->assertStringStartsWith('reports/', $report->file_path);
        $this->assertStringEndsWith('.json', $report->file_path);

        $payload = json_decode(Storage::disk('local')->get($report->file_path), true);
        $this->assertSame('Laporan Akhir Tahun 2026', $payload['meta']['title']);
        $this->assertCount(1, $payload['data']['work_programs']);
        $this->assertSame('Rapat Kerja Tahunan', $payload['data']['activities'][0]['title']);
        $this->assertSame('Tugas Selesai', $payload['data']['tasks'][0]['title']);
        $this->assertSame('Evaluasi nyata untuk laporan', $payload['data']['evaluations'][0]['results']);
        $this->assertSame(750000.0, (float) $payload['data']['finance']['total_income']);

        $this->assertSame($transactionsBefore, FinancialTransaction::count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'generate_report',
            'module' => 'reports',
            'target_id' => $report->id,
        ]);
    }

    public function test_generate_report_handles_empty_data_and_invalid_sources(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        $this->postJson('/internal/reports/generate', [
            'title' => 'Laporan Kosong',
            'report_type' => 'organization_summary',
            'sources' => ['invalid-source'],
        ])->assertStatus(422)->assertJsonValidationErrors(['sources.0']);

        $response = $this->postJson('/internal/reports/generate', [
            'title' => 'Laporan Kosong',
            'report_type' => 'organization_summary',
            'sources' => ['evaluations', 'finance'],
        ])->assertCreated();

        $report = Report::firstOrFail();
        $payload = json_decode(Storage::disk('local')->get($report->file_path), true);
        $this->assertSame([], $payload['data']['evaluations']);
        $this->assertSame(0.0, (float) $payload['data']['finance']['total_income']);
        $this->assertSame(0.0, (float) $payload['data']['finance']['balance']);
    }

    public function test_report_list_detail_download_update_delete_and_audit(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        $report = $this->postJson('/internal/reports/generate', [
            'title' => 'Laporan Awal',
            'report_type' => 'work_program_report',
            'sources' => ['work_programs'],
        ])->assertCreated()->json('data.id');

        $this->postJson('/internal/reports/generate', [
            'title' => 'Laporan Kegiatan',
            'report_type' => 'activity_report',
            'sources' => ['activities'],
        ])->assertCreated();

        $this->getJson('/internal/reports')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/internal/reports?report_type=work_program_report')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/internal/reports?search=Laporan Kegiatan')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/internal/reports?per_page=1')->assertOk()->assertJsonPath('per_page', 1)->assertJsonCount(1, 'data');

        $this->getJson("/internal/reports/{$report}")->assertOk()->assertJsonPath('data.title', 'Laporan Awal');
        $this->get("/internal/reports/{$report}/download")->assertOk();

        $this->putJson("/internal/reports/{$report}", ['title' => 'Laporan Revisi'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Laporan Revisi');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'update_report',
            'module' => 'reports',
            'target_id' => $report,
        ]);

        $path = Report::findOrFail($report)->file_path;
        Storage::disk('local')->assertExists($path);

        $this->deleteJson("/internal/reports/{$report}")->assertOk();
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete_report',
            'module' => 'reports',
            'target_id' => $report,
        ]);
    }

    public function test_guest_and_ketua_report_access_rules(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);
        $reportId = $this->postJson('/internal/reports/generate', [
            'title' => 'Laporan RBAC',
            'report_type' => 'organization_summary',
            'sources' => ['work_programs'],
        ])->assertCreated()->json('data.id');

        auth()->logout();
        $this->getJson('/internal/reports')->assertUnauthorized();
        $this->getJson("/internal/reports/{$reportId}")->assertUnauthorized();
        $this->getJson("/internal/reports/{$reportId}/download")->assertUnauthorized();
        $this->postJson('/internal/reports/generate', [])->assertUnauthorized();

        $this->actingAs($this->ketua);
        $this->getJson('/internal/reports')->assertOk();
        $this->getJson("/internal/reports/{$reportId}")->assertOk();
        $this->get("/internal/reports/{$reportId}/download")->assertOk();
        $this->postJson('/internal/reports/generate', [])->assertForbidden();
        $this->putJson("/internal/reports/{$reportId}", [])->assertForbidden();
        $this->deleteJson("/internal/reports/{$reportId}")->assertForbidden();
    }

    public function test_report_exports_support_pdf_xlsx_and_docx_without_changing_finance(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        $category = FinancialCategory::create(['name' => 'Dana Ekspor', 'type' => 'income']);
        FinancialTransaction::create([
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 125000,
            'transaction_date' => '2026-12-02',
            'description' => 'Transaksi ekspor',
            'created_by' => $this->sekretaris->id,
        ]);
        $transactionsBefore = FinancialTransaction::count();

        $this->postJson('/internal/reports/generate', [
            'title' => 'Laporan Format Salah',
            'report_type' => 'organization_summary',
            'format' => 'html',
        ])->assertStatus(422)->assertJsonValidationErrors(['format']);

        foreach (['pdf', 'xlsx', 'docx'] as $format) {
            $title = 'Laporan-' . strtoupper($format);

            $response = $this->postJson('/internal/reports/generate', [
                'title' => $title,
                'report_type' => 'organization_summary',
                'format' => $format,
                'sources' => ['work_programs', 'activities', 'tasks', 'evaluations', 'finance'],
            ])->assertCreated()
                ->assertJsonPath('data.title', $title)
                ->assertJsonPath('data.format', $format);

            $report = Report::findOrFail($response->json('data.id'));

            $this->assertSame($format, $report->format);
            $this->assertStringStartsWith('reports/', $report->file_path);
            $this->assertStringEndsWith('.' . $format, $report->file_path);
            Storage::disk('local')->assertExists($report->file_path);

            $path = Storage::disk('local')->path($report->file_path);
            $contents = file_get_contents($path);
            $this->assertIsString($contents);
            $this->assertNotSame('', $contents);

            if ($format === 'pdf') {
                $this->assertStringStartsWith('%PDF-', $contents);
            } elseif ($format === 'xlsx') {
                $zip = new \ZipArchive();
                $this->assertTrue($zip->open($path));
                $this->assertNotFalse($zip->locateName('xl/workbook.xml'));
                $zip->close();

                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
                $this->assertGreaterThanOrEqual(2, $spreadsheet->getSheetCount());
                $this->assertSame('Ringkasan', $spreadsheet->getSheet(0)->getTitle());
            } else {
                $zip = new \ZipArchive();
                $this->assertTrue($zip->open($path));
                $this->assertNotFalse($zip->locateName('word/document.xml'));
                $zip->close();

                $phpWord = \PhpOffice\PhpWord\IOFactory::load($path);
                $this->assertNotEmpty($phpWord->getSections());
            }

            $download = $this->get("/internal/reports/{$report->id}/download")->assertOk();
            $this->assertStringContainsString(
                "attachment; filename={$title}.{$format}",
                (string) $download->headers->get('content-disposition')
            );

            $audit = \App\Models\AuditLog::where('action', 'generate_report')
                ->where('module', 'reports')
                ->where('target_id', $report->id)
                ->firstOrFail();
            $this->assertSame($format, $audit->new_values['format'] ?? null);
        }

        $this->assertSame($transactionsBefore, FinancialTransaction::count());
        $this->assertDatabaseCount('reports', 3);
    }

    public function test_report_download_sanitizes_title_and_rejects_path_outside_private_storage(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        $reportId = $this->postJson('/internal/reports/generate', [
            'title' => '../../evil',
            'report_type' => 'organization_summary',
            'format' => 'pdf',
            'sources' => ['work_programs'],
        ])->assertCreated()->json('data.id');

        $download = $this->get("/internal/reports/{$reportId}/download")->assertOk();
        $disposition = (string) $download->headers->get('content-disposition');
        $this->assertSame('attachment; filename=evil.pdf', $disposition);
        $this->assertStringNotContainsString('..', $disposition);

        $report = Report::findOrFail($reportId);
        $report->file_path = '../../../.env';
        $report->save();

        $this->getJson("/internal/reports/{$reportId}/download")->assertStatus(500);
    }

    public function test_xlsx_export_forces_user_text_to_string_cells_and_preserves_normal_values(): void
    {
        Storage::fake('local');

        $payload = [
            'meta' => [
                'title' => '=HYPERLINK("http://evil.example","klik")',
                'report_type' => 'organization_summary',
                'generated_at' => '2026-12-21T10:00:00+07:00',
                'generated_by' => ['name' => '+Dibuat'],
                'sources' => ['tasks'],
                'filters' => [],
            ],
            'summary' => [
                'tasks' => ['count' => 2],
            ],
            'data' => [
                'tasks' => [
                    ['title' => '=SUM(1,1)', 'amount' => 1250.5, 'count' => 42, 'active' => true, 'created_at' => new \DateTimeImmutable('2026-12-21 10:00:00')],
                    ['title' => '+1+1', 'amount' => 10, 'count' => 1, 'active' => false, 'created_at' => new \DateTimeImmutable('2026-12-22 11:00:00')],
                    ['title' => '-1+1', 'amount' => 20, 'count' => 2, 'active' => true, 'created_at' => new \DateTimeImmutable('2026-12-23 12:00:00')],
                    ['title' => '@SUM(1,1)', 'amount' => 30, 'count' => 3, 'active' => true, 'created_at' => new \DateTimeImmutable('2026-12-24 13:00:00')],
                    ['title' => 'Teks normal', 'amount' => 40, 'count' => 4, 'active' => true, 'created_at' => new \DateTimeImmutable('2026-12-25 14:00:00')],
                ],
            ],
        ];

        $binary = $this->app->make(ReportExportService::class)->export($payload, 'xlsx');
        Storage::disk('local')->put('reports/test-formula.xlsx', $binary);
        $path = Storage::disk('local')->path('reports/test-formula.xlsx');

        $spreadsheet = SpreadsheetIOFactory::load($path);
        $summary = $spreadsheet->getSheet(0);

        $this->assertSame(DataType::TYPE_STRING, $summary->getCell('B1')->getDataType());
        $this->assertSame('=HYPERLINK("http://evil.example","klik")', $summary->getCell('B1')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $summary->getCell('B4')->getDataType());
        $this->assertSame('+Dibuat', $summary->getCell('B4')->getValue());

        $sheet = $spreadsheet->getSheetByName('Tasks');
        $this->assertNotNull($sheet);
        $this->assertSame('title', $sheet->getCell('A1')->getValue());

        foreach (['=SUM(1,1)', '+1+1', '-1+1', '@SUM(1,1)'] as $offset => $malicious) {
            $row = $offset + 2;
            $this->assertSame($malicious, $sheet->getCell('A' . $row)->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A' . $row)->getDataType());
        }

        $this->assertSame('Teks normal', $sheet->getCell('A6')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('A6')->getDataType());

        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('B2')->getDataType());
        $this->assertEquals(1250.5, $sheet->getCell('B2')->getValue());
        $this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('C2')->getDataType());
        $this->assertEquals(42, $sheet->getCell('C2')->getValue());
        $this->assertSame(DataType::TYPE_BOOL, $sheet->getCell('D2')->getDataType());
        $this->assertTrue($sheet->getCell('D2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('E2')->getDataType());
        $this->assertSame('2026-12-21 10:00:00', $sheet->getCell('E2')->getValue());
    }
}
