<?php

namespace Tests\MariaDb;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Evaluation;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\Member;
use App\Models\Report;
use App\Models\Task;
use App\Models\WorkProgram;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class MariaDbFinanceReportingIntegrationTest extends MariaDbIntegrationTestCase
{
    public function test_finance_categories_transactions_balance_attachments_and_audit(): void
    {
        $admins = $this->seedAdmins();
        $sekretaris = $admins['sekretaris'];
        $ketua = $admins['ketua'];

        $this->actingAs($sekretaris);

        // Categories: create, duplicate guard, update, unused type change.
        $incomeCategory = $this->postJson('/internal/finance/categories', [
            'name' => 'Dana Sponsor ' . $this->suffix,
            'type' => 'income',
            'description' => 'Pemasukan sponsor',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Dana Sponsor ' . $this->suffix)
            ->assertJsonPath('data.type', 'income');
        $incomeCategoryId = $incomeCategory->json('data.id');
        $this->assertDatabaseHas('financial_categories', [
            'id' => $incomeCategoryId,
            'name' => 'Dana Sponsor ' . $this->suffix,
            'type' => 'income',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'create',
            'module' => 'financial_categories',
            'target_id' => $incomeCategoryId,
        ]);

        $this->postJson('/internal/finance/categories', [
            'name' => 'Dana Sponsor ' . $this->suffix,
            'type' => 'income',
        ])->assertStatus(422)->assertJsonValidationErrors(['name_unique']);
        $this->postJson('/internal/finance/categories', [
            'name' => '',
            'type' => 'transfer',
        ])->assertStatus(422)->assertJsonValidationErrors(['name', 'type']);

        $expenseCategoryId = $this->postJson('/internal/finance/categories', [
            'name' => 'Konsumsi ' . $this->suffix,
            'type' => 'expense',
        ])->assertCreated()->json('data.id');
        $unusedCategoryId = $this->postJson('/internal/finance/categories', [
            'name' => 'Kategori Bebas ' . $this->suffix,
            'type' => 'income',
        ])->assertCreated()->json('data.id');

        $this->putJson("/internal/finance/categories/{$unusedCategoryId}", [
            'name' => 'Kategori Bebas Diubah ' . $this->suffix,
            'type' => 'expense',
        ])->assertOk()->assertJsonPath('data.type', 'expense');
        $this->deleteJson("/internal/finance/categories/{$unusedCategoryId}")
            ->assertOk()
            ->assertJsonPath('message', 'Kategori keuangan dihapus.');
        $this->assertDatabaseMissing('financial_categories', ['id' => $unusedCategoryId]);

        $this->putJson("/internal/finance/categories/{$incomeCategoryId}", [
            'name' => 'Dana Sponsor Revisi ' . $this->suffix,
            'type' => 'income',
        ])->assertOk()->assertJsonPath('data.name', 'Dana Sponsor Revisi ' . $this->suffix);

        // Transactions: income, expense, validation, category type mismatch.
        $incomeOneId = $this->postJson('/internal/finance/transactions', [
            'category_id' => $incomeCategoryId,
            'type' => 'income',
            'amount' => 1500000,
            'transaction_date' => '2026-12-05',
            'description' => 'Sponsor A ' . $this->suffix,
            'notes' => 'Transfer bank',
        ])->assertCreated()
            ->assertJsonPath('message', 'Transaksi keuangan berhasil dicatat.')
            ->assertJsonPath('data.amount', '1500000.00')
            ->assertJsonPath('data.type', 'income')
            ->json('data.id');

        $incomeTwoId = $this->postJson('/internal/finance/transactions', [
            'category_id' => $incomeCategoryId,
            'type' => 'income',
            'amount' => 500000.25,
            'transaction_date' => '2026-12-06',
            'description' => 'Sponsor B ' . $this->suffix,
        ])->assertCreated()->json('data.id');

        $expenseId = $this->postJson('/internal/finance/transactions', [
            'category_id' => $expenseCategoryId,
            'type' => 'expense',
            'amount' => 300000.50,
            'transaction_date' => '2026-12-20',
            'description' => 'Konsumsi peserta ' . $this->suffix,
        ])->assertCreated()
            ->assertJsonPath('data.type', 'expense')
            ->json('data.id');

        $this->assertDatabaseHas('financial_transactions', [
            'id' => $incomeOneId,
            'category_id' => $incomeCategoryId,
            'type' => 'income',
            'amount' => 1500000.00,
            'created_by' => $sekretaris->id,
        ]);
        $this->assertDatabaseHas('financial_transactions', [
            'id' => $expenseId,
            'category_id' => $expenseCategoryId,
            'type' => 'expense',
            'amount' => 300000.50,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'create',
            'module' => 'financial_transactions',
            'target_id' => $incomeOneId,
        ]);

        $this->postJson('/internal/finance/transactions', [
            'category_id' => $expenseCategoryId,
            'type' => 'income',
            'amount' => 1000,
            'transaction_date' => '2026-12-20',
            'description' => 'Tipe tidak cocok',
        ])->assertStatus(422)->assertJsonValidationErrors(['category_id']);
        $this->postJson('/internal/finance/transactions', [
            'category_id' => $incomeCategoryId,
            'type' => 'income',
            'amount' => -5,
            'transaction_date' => '20-12-2026',
            'description' => '',
        ])->assertStatus(422)->assertJsonValidationErrors(['amount', 'transaction_date', 'description']);
        $this->assertSame(3, FinancialTransaction::count());

        // MariaDB summary uses DATE_FORMAT period grouping and consistent balance.
        $summary = $this->getJson('/internal/finance/summary')
            ->assertOk()
            ->assertJsonPath('total_income', 2000000.25)
            ->assertJsonPath('total_expense', 300000.5)
            ->assertJsonPath('balance', 1699999.75)
            ->assertJsonPath('income_count', 2)
            ->assertJsonPath('expense_count', 1)
            ->assertJsonPath('transactions_count', 3)
            ->assertJsonPath('by_period.0.period', '2026-12')
            ->assertJsonPath('by_period.0.balance', 1699999.75)
            ->assertJsonPath('by_category.0.transactions_count', 2);
        $this->assertNotEmpty($summary->json('by_category'));

        $this->getJson('/internal/finance/summary?date_from=2026-12-06&date_to=2026-12-31')
            ->assertOk()
            ->assertJsonPath('total_income', 500000.25)
            ->assertJsonPath('total_expense', 300000.5)
            ->assertJsonPath('balance', 199999.75)
            ->assertJsonPath('transactions_count', 2);

        // Transaction filters, show, update.
        $this->getJson('/internal/finance/transactions')
            ->assertOk()->assertJsonPath('total', 3);
        $this->getJson('/internal/finance/transactions?type=income')
            ->assertOk()->assertJsonPath('total', 2);
        $this->getJson("/internal/finance/transactions?category_id={$expenseCategoryId}")
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $expenseId);
        $this->getJson('/internal/finance/transactions?date_from=2026-12-06')
            ->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/internal/finance/transactions?search=' . urlencode('Konsumsi peserta'))
            ->assertOk()->assertJsonPath('total', 1);
        $this->getJson("/internal/finance/transactions/{$incomeOneId}")
            ->assertOk()
            ->assertJsonPath('data.description', 'Sponsor A ' . $this->suffix)
            ->assertJsonPath('data.category.id', $incomeCategoryId);

        $this->putJson("/internal/finance/transactions/{$incomeTwoId}", [
            'amount' => 600000.75,
            'description' => 'Sponsor B direvisi ' . $this->suffix,
        ])->assertOk()
            ->assertJsonPath('message', 'Transaksi keuangan berhasil diperbarui.')
            ->assertJsonPath('data.amount', '600000.75')
            ->assertJsonPath('data.description', 'Sponsor B direvisi ' . $this->suffix);
        $this->assertDatabaseHas('financial_transactions', [
            'id' => $incomeTwoId,
            'amount' => 600000.75,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'update',
            'module' => 'financial_transactions',
            'target_id' => $incomeTwoId,
        ]);
        $this->putJson("/internal/finance/transactions/{$incomeTwoId}", [
            'category_id' => $expenseCategoryId,
        ])->assertStatus(422)->assertJsonValidationErrors(['category_id']);

        // Used category type change is blocked; used category deletion is blocked.
        $this->putJson("/internal/finance/categories/{$incomeCategoryId}", [
            'name' => 'Dana Sponsor Revisi ' . $this->suffix,
            'type' => 'expense',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Tipe kategori tidak dapat diubah karena sudah digunakan oleh transaksi yang ada.');
        $this->assertDatabaseHas('financial_categories', ['id' => $incomeCategoryId, 'type' => 'income']);
        $this->deleteJson("/internal/finance/categories/{$incomeCategoryId}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Kategori tidak dapat dihapus karena sudah digunakan oleh transaksi.');
        $this->assertDatabaseHas('financial_categories', ['id' => $incomeCategoryId]);

        // Private attachment upload, download, authorization, replacement and delete.
        $attachmentUpload = $this->post("/internal/finance/transactions/{$expenseId}/attachments", [
            'attachment' => $this->makePngUploadedFile('bukti-' . $this->suffix . '.png'),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('message', 'Lampiran bukti transaksi berhasil diunggah.')
            ->assertJsonPath('data.original_filename', 'bukti-' . $this->suffix . '.png');
        $attachmentId = $attachmentUpload->json('data.id');
        $attachmentPath = $attachmentUpload->json('data.file_path');
        $this->assertStringStartsWith('finance/', $attachmentPath);
        Storage::disk('local')->assertExists($attachmentPath);
        $this->assertDatabaseHas('financial_attachments', [
            'id' => $attachmentId,
            'transaction_id' => $expenseId,
            'file_path' => $attachmentPath,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'upload_attachment',
            'module' => 'financial_attachments',
            'target_id' => $attachmentId,
        ]);

        $download = $this->get("/internal/finance/attachments/{$attachmentId}/download")->assertOk();
        $this->assertStringContainsString('bukti-' . $this->suffix . '.png', (string) $download->headers->get('content-disposition'));
        $this->post("/internal/finance/transactions/{$expenseId}/attachments", [
            'attachment' => \Illuminate\Http\UploadedFile::fake()->createWithContent('script.txt', 'not allowed'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors(['attachment']);

        // Ketua has read-only access, including private attachment download.
        $this->actingAs($ketua);
        $this->getJson('/internal/finance/summary')->assertOk();
        $this->getJson('/internal/finance/transactions')->assertOk();
        $this->getJson("/internal/finance/transactions/{$expenseId}")->assertOk();
        $this->get("/internal/finance/attachments/{$attachmentId}/download")->assertOk();
        $this->postJson('/internal/finance/categories', [
            'name' => 'Ketua Dilarang',
            'type' => 'income',
        ])->assertForbidden();
        $this->postJson('/internal/finance/transactions', [
            'category_id' => $incomeCategoryId,
            'type' => 'income',
            'amount' => 100,
            'transaction_date' => '2026-12-20',
            'description' => 'Ketua Dilarang',
        ])->assertForbidden();
        $this->deleteJson("/internal/finance/transactions/{$expenseId}")->assertForbidden();

        // Guest is denied private attachment and finance endpoints.
        $this->app['auth']->forgetGuards();
        auth()->logout();
        $this->getJson('/internal/finance/summary')->assertUnauthorized();
        $this->getJson("/internal/finance/attachments/{$attachmentId}/download")->assertUnauthorized();
        $this->assertDatabaseMissing('financial_categories', ['name' => 'Ketua Dilarang']);

        // Delete attachment and transaction remove private files and cascade rows.
        $this->actingAs($sekretaris);
        $this->deleteJson("/internal/finance/attachments/{$attachmentId}")
            ->assertOk()
            ->assertJsonPath('message', 'Lampiran bukti transaksi dihapus.');
        $this->assertDatabaseMissing('financial_attachments', ['id' => $attachmentId]);
        Storage::disk('local')->assertMissing($attachmentPath);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete_attachment',
            'module' => 'financial_attachments',
            'target_id' => $attachmentId,
        ]);

        $secondUpload = $this->post("/internal/finance/transactions/{$expenseId}/attachments", [
            'attachment' => $this->makePngUploadedFile('bukti-kedua-' . $this->suffix . '.png'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $secondPath = $secondUpload->json('data.file_path');
        Storage::disk('local')->assertExists($secondPath);

        $this->deleteJson("/internal/finance/transactions/{$expenseId}")
            ->assertOk()
            ->assertJsonPath('message', 'Transaksi keuangan dihapus.');
        $this->assertDatabaseMissing('financial_transactions', ['id' => $expenseId]);
        $this->assertDatabaseMissing('financial_attachments', ['transaction_id' => $expenseId]);
        Storage::disk('local')->assertMissing($secondPath);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete',
            'module' => 'financial_transactions',
            'target_id' => $expenseId,
        ]);

        // Balance is recomputed after deletes.
        $this->getJson('/internal/finance/summary')
            ->assertOk()
            ->assertJsonPath('total_income', 2100000.75)
            ->assertJsonPath('total_expense', 0)
            ->assertJsonPath('balance', 2100000.75)
            ->assertJsonPath('transactions_count', 2);

        // Once all transactions are deleted, the category can be deleted.
        $this->deleteJson("/internal/finance/categories/{$expenseCategoryId}")->assertOk();
        $this->assertDatabaseMissing('financial_categories', ['id' => $expenseCategoryId]);
    }

    public function test_evaluations_crud_validation_filters_and_audit(): void
    {
        $admins = $this->seedAdmins();
        $sekretaris = $admins['sekretaris'];
        $ketua = $admins['ketua'];

        $program = WorkProgram::create([
            'title' => 'Program Evaluasi ' . $this->suffix,
            'period_year' => 2026,
            'status' => 'ongoing',
            'created_by' => $sekretaris->id,
        ]);
        $activity = Activity::create([
            'work_program_id' => $program->id,
            'title' => 'Kegiatan Evaluasi ' . $this->suffix,
            'status' => 'completed',
            'is_public' => false,
            'created_by' => $sekretaris->id,
        ]);
        $secondProgram = WorkProgram::create([
            'title' => 'Program Lain ' . $this->suffix,
            'period_year' => 2026,
            'status' => 'planned',
            'created_by' => $sekretaris->id,
        ]);

        $this->actingAs($sekretaris);

        $create = $this->postJson('/internal/evaluations', [
            'work_program_id' => $program->id,
            'activity_id' => $activity->id,
            'results' => 'Kegiatan berjalan sesuai rencana ' . $this->suffix,
            'obstacles' => 'Waktu persiapan singkat',
            'solutions' => 'Koordinasi lebih awal',
            'recommendations' => 'Tambah waktu persiapan',
        ])->assertCreated()
            ->assertJsonPath('message', 'Evaluasi berhasil dicatat.')
            ->assertJsonPath('data.results', 'Kegiatan berjalan sesuai rencana ' . $this->suffix)
            ->assertJsonPath('data.work_program.id', $program->id)
            ->assertJsonPath('data.activity.id', $activity->id)
            ->assertJsonPath('data.creator.id', $sekretaris->id);
        $evaluationId = $create->json('data.id');

        $this->assertDatabaseHas('evaluations', [
            'id' => $evaluationId,
            'work_program_id' => $program->id,
            'activity_id' => $activity->id,
            'results' => 'Kegiatan berjalan sesuai rencana ' . $this->suffix,
            'created_by' => $sekretaris->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'create',
            'module' => 'evaluations',
            'target_id' => $evaluationId,
        ]);

        $this->postJson('/internal/evaluations', [
            'work_program_id' => $program->id,
            'results' => 'Evaluasi program saja ' . $this->suffix,
        ])->assertCreated();
        $this->postJson('/internal/evaluations', [
            'work_program_id' => $secondProgram->id,
            'results' => 'Evaluasi program kedua ' . $this->suffix,
        ])->assertCreated();

        $this->postJson('/internal/evaluations', ['results' => ''])
            ->assertStatus(422)->assertJsonValidationErrors(['results']);
        $this->postJson('/internal/evaluations', ['results' => 'Tanpa target'])
            ->assertStatus(422)->assertJsonValidationErrors(['work_program_id']);
        $this->postJson('/internal/evaluations', [
            'activity_id' => 999999,
            'results' => 'Target tidak ada',
        ])->assertStatus(422)->assertJsonValidationErrors(['activity_id']);
        $this->assertSame(3, Evaluation::count());

        $this->getJson('/internal/evaluations')->assertOk()->assertJsonPath('total', 3);
        $this->getJson('/internal/evaluations?work_program_id=' . $program->id)
            ->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/internal/evaluations?activity_id=' . $activity->id)
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $evaluationId);
        $this->getJson('/internal/evaluations?search=' . urlencode('rencana ' . $this->suffix))
            ->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/internal/evaluations?per_page=2')
            ->assertOk()->assertJsonPath('per_page', 2)->assertJsonPath('total', 3)->assertJsonCount(2, 'data');
        $this->getJson("/internal/evaluations/{$evaluationId}")
            ->assertOk()
            ->assertJsonPath('data.id', $evaluationId)
            ->assertJsonPath('data.obstacles', 'Waktu persiapan singkat');

        $this->putJson("/internal/evaluations/{$evaluationId}", [
            'results' => 'Hasil evaluasi revisi ' . $this->suffix,
            'recommendations' => 'Rekomendasi baru',
        ])->assertOk()
            ->assertJsonPath('message', 'Evaluasi berhasil diperbarui.')
            ->assertJsonPath('data.results', 'Hasil evaluasi revisi ' . $this->suffix)
            ->assertJsonPath('data.recommendations', 'Rekomendasi baru');
        $this->assertDatabaseHas('evaluations', [
            'id' => $evaluationId,
            'results' => 'Hasil evaluasi revisi ' . $this->suffix,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'update',
            'module' => 'evaluations',
            'target_id' => $evaluationId,
        ]);
        $this->putJson("/internal/evaluations/{$evaluationId}", [
            'work_program_id' => null,
            'activity_id' => null,
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Evaluasi harus dikaitkan dengan program kerja dan/atau kegiatan.');

        $this->actingAs($ketua);
        $this->getJson('/internal/evaluations')->assertOk();
        $this->getJson("/internal/evaluations/{$evaluationId}")->assertOk();
        $this->postJson('/internal/evaluations', ['results' => 'Ketua Dilarang'])
            ->assertForbidden();
        $this->putJson("/internal/evaluations/{$evaluationId}", ['results' => 'Ketua Dilarang'])
            ->assertForbidden();
        $this->deleteJson("/internal/evaluations/{$evaluationId}")->assertForbidden();
        $this->assertDatabaseHas('evaluations', [
            'id' => $evaluationId,
            'results' => 'Hasil evaluasi revisi ' . $this->suffix,
        ]);

        $this->actingAs($sekretaris);
        $this->deleteJson("/internal/evaluations/{$evaluationId}")
            ->assertOk()
            ->assertJsonPath('message', 'Evaluasi dihapus.');
        $this->assertDatabaseMissing('evaluations', ['id' => $evaluationId]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete',
            'module' => 'evaluations',
            'target_id' => $evaluationId,
        ]);

        $this->app['auth']->forgetGuards();
        auth()->logout();
        $this->getJson('/internal/evaluations')->assertUnauthorized();
    }

    public function test_reports_generate_json_pdf_xlsx_docx_archive_download_and_manage(): void
    {
        $admins = $this->seedAdmins();
        $sekretaris = $admins['sekretaris'];
        $ketua = $admins['ketua'];

        $program = WorkProgram::create([
            'title' => 'Program Laporan ' . $this->suffix,
            'period_year' => 2026,
            'status' => 'ongoing',
            'created_by' => $sekretaris->id,
        ]);
        $activity = Activity::create([
            'work_program_id' => $program->id,
            'title' => 'Kegiatan Laporan ' . $this->suffix,
            'status' => 'completed',
            'is_public' => false,
            'created_by' => $sekretaris->id,
        ]);
        Task::create([
            'work_program_id' => $program->id,
            'title' => 'Tugas Laporan ' . $this->suffix,
            'status' => 'Selesai',
            'created_by' => $sekretaris->id,
        ]);
        Evaluation::create([
            'work_program_id' => $program->id,
            'activity_id' => $activity->id,
            'results' => 'Evaluasi laporan ' . $this->suffix,
            'created_by' => $sekretaris->id,
        ]);
        $category = FinancialCategory::create([
            'name' => 'Dana Laporan ' . $this->suffix,
            'type' => 'income',
        ]);
        FinancialTransaction::create([
            'category_id' => $category->id,
            'activity_id' => $activity->id,
            'type' => 'income',
            'amount' => 750000,
            'transaction_date' => '2026-12-02',
            'description' => 'Sponsor laporan',
            'created_by' => $sekretaris->id,
        ]);
        $transactionsBefore = FinancialTransaction::count();

        $this->actingAs($sekretaris);

        // Validation errors.
        $this->postJson('/internal/reports/generate', [
            'title' => 'Format Salah',
            'report_type' => 'organization_summary',
            'format' => 'html',
        ])->assertStatus(422)->assertJsonValidationErrors(['format']);
        $this->postJson('/internal/reports/generate', [
            'title' => 'Sumber Salah',
            'report_type' => 'organization_summary',
            'sources' => ['invalid-source'],
        ])->assertStatus(422)->assertJsonValidationErrors(['sources.0']);
        $this->postJson('/internal/reports/generate', [
            'title' => '',
            'report_type' => '',
        ])->assertStatus(422)->assertJsonValidationErrors(['title', 'report_type']);

        // JSON report content is generated from actual database rows.
        $jsonReportId = $this->postJson('/internal/reports/generate', [
            'title' => 'Laporan JSON ' . $this->suffix,
            'report_type' => 'organization_summary',
            'sources' => ['work_programs', 'activities', 'tasks', 'evaluations', 'finance'],
            'work_program_id' => $program->id,
            'activity_id' => $activity->id,
        ])->assertCreated()
            ->assertJsonPath('message', 'Laporan berhasil dibuat dan diarsipkan.')
            ->assertJsonPath('data.title', 'Laporan JSON ' . $this->suffix)
            ->assertJsonPath('data.report_type', 'organization_summary')
            ->assertJsonPath('data.format', 'json')
            ->assertJsonPath('data.generator.id', $sekretaris->id)
            ->json('data.id');

        $jsonReport = Report::findOrFail($jsonReportId);
        $this->assertStringStartsWith('reports/', $jsonReport->file_path);
        $this->assertStringEndsWith('.json', $jsonReport->file_path);
        Storage::disk('local')->assertExists($jsonReport->file_path);
        $payload = json_decode(Storage::disk('local')->get($jsonReport->file_path), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Laporan JSON ' . $this->suffix, $payload['meta']['title']);
        $this->assertSame(1, $payload['meta']['schema_version'] ?? $jsonReport->parameters['schema_version']);
        $this->assertSame('Kegiatan Laporan ' . $this->suffix, $payload['data']['activities'][0]['title']);
        $this->assertSame('Tugas Laporan ' . $this->suffix, $payload['data']['tasks'][0]['title']);
        $this->assertSame('Evaluasi laporan ' . $this->suffix, $payload['data']['evaluations'][0]['results']);
        $this->assertEquals(750000.0, (float) $payload['data']['finance']['total_income']);
        $this->assertSame(1, $jsonReport->parameters['schema_version']);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'generate_report',
            'module' => 'reports',
            'target_id' => $jsonReportId,
        ]);

        // Binary exports: PDF, XLSX, DOCX.
        $binaryIds = [];
        foreach (['pdf', 'xlsx', 'docx'] as $format) {
            $title = 'Laporan ' . strtoupper($format) . ' ' . $this->suffix;
            $response = $this->postJson('/internal/reports/generate', [
                'title' => $title,
                'report_type' => 'organization_summary',
                'format' => $format,
                'sources' => ['work_programs', 'activities', 'tasks', 'evaluations', 'finance'],
            ])->assertCreated()
                ->assertJsonPath('data.format', $format)
                ->assertJsonPath('data.title', $title);

            $report = Report::findOrFail($response->json('data.id'));
            $binaryIds[$format] = $report->id;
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
                $zip = new ZipArchive();
                $this->assertTrue($zip->open($path));
                $this->assertNotFalse($zip->locateName('xl/workbook.xml'));
                $zip->close();
            } else {
                $zip = new ZipArchive();
                $this->assertTrue($zip->open($path));
                $this->assertNotFalse($zip->locateName('word/document.xml'));
                $zip->close();
            }

            $download = $this->get("/internal/reports/{$report->id}/download")->assertOk();
            $disposition = (string) $download->headers->get('content-disposition');
            $this->assertStringContainsString("attachment; filename=\"{$title}.{$format}\"", $disposition);
        }

        $this->assertSame($transactionsBefore, FinancialTransaction::count());
        $this->assertSame(4, Report::count());

        // List filters, detail, download and update metadata.
        $this->getJson('/internal/reports')->assertOk()->assertJsonPath('total', 4);
        $this->getJson('/internal/reports?report_type=organization_summary')
            ->assertOk()->assertJsonPath('total', 4);
        $this->getJson('/internal/reports?search=' . urlencode('Laporan JSON ' . $this->suffix))
            ->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/internal/reports?per_page=2')
            ->assertOk()->assertJsonPath('per_page', 2)->assertJsonCount(2, 'data');
        $this->getJson("/internal/reports/{$jsonReportId}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Laporan JSON ' . $this->suffix)
            ->assertJsonPath('data.generator.id', $sekretaris->id);
        $this->get("/internal/reports/{$jsonReportId}/download")->assertOk();

        $this->putJson("/internal/reports/{$jsonReportId}", [
            'title' => 'Laporan JSON Revisi ' . $this->suffix,
        ])->assertOk()
            ->assertJsonPath('message', 'Metadata laporan berhasil diperbarui.')
            ->assertJsonPath('data.title', 'Laporan JSON Revisi ' . $this->suffix);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'update_report',
            'module' => 'reports',
            'target_id' => $jsonReportId,
        ]);

        // Ketua may view/download, but cannot generate/update/delete.
        $this->actingAs($ketua);
        $this->getJson('/internal/reports')->assertOk();
        $this->getJson("/internal/reports/{$jsonReportId}")->assertOk();
        $this->get("/internal/reports/{$jsonReportId}/download")->assertOk();
        $this->postJson('/internal/reports/generate', [
            'title' => 'Ketua Dilarang',
            'report_type' => 'organization_summary',
        ])->assertForbidden();
        $this->putJson("/internal/reports/{$jsonReportId}", ['title' => 'Ketua Dilarang'])
            ->assertForbidden();
        $this->deleteJson("/internal/reports/{$jsonReportId}")->assertForbidden();
        $this->assertDatabaseHas('reports', [
            'id' => $jsonReportId,
            'title' => 'Laporan JSON Revisi ' . $this->suffix,
        ]);

        // Delete removes archived private file and writes audit log.
        $this->actingAs($sekretaris);
        $pathToDelete = Report::findOrFail($jsonReportId)->file_path;
        $this->deleteJson("/internal/reports/{$jsonReportId}")
            ->assertOk()
            ->assertJsonPath('message', 'Laporan dihapus.');
        $this->assertDatabaseMissing('reports', ['id' => $jsonReportId]);
        Storage::disk('local')->assertMissing($pathToDelete);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete_report',
            'module' => 'reports',
            'target_id' => $jsonReportId,
        ]);

        $this->app['auth']->forgetGuards();
        auth()->logout();
        $this->getJson('/internal/reports')->assertUnauthorized();
        $this->getJson("/internal/reports/{$binaryIds['pdf']}/download")->assertUnauthorized();
    }

    public function test_public_contents_draft_published_visibility_crud_and_audit(): void
    {
        $admins = $this->seedAdmins();
        $sekretaris = $admins['sekretaris'];
        $ketua = $admins['ketua'];

        $this->actingAs($sekretaris);

        $draftId = $this->postJson('/internal/public-contents', [
            'title' => 'Artikel Draft ' . $this->suffix,
            'slug' => 'artikel-draft-' . $this->suffix,
            'content' => 'Isi artikel draft',
        ])->assertCreated()
            ->assertJsonPath('message', 'Konten publik berhasil dibuat.')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.updated_by', $sekretaris->id)
            ->assertJsonPath('data.updater.name', 'Sekretaris ' . $this->suffix)
            ->json('data.id');

        $publishedId = $this->postJson('/internal/public-contents', [
            'title' => 'Artikel Publik ' . $this->suffix,
            'slug' => 'artikel-publik-' . $this->suffix,
            'content' => 'Isi artikel publik',
            'status' => 'published',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'published')
            ->json('data.id');

        $this->assertDatabaseHas('public_contents', [
            'id' => $draftId,
            'slug' => 'artikel-draft-' . $this->suffix,
            'status' => 'draft',
            'updated_by' => $sekretaris->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'create',
            'module' => 'public_contents',
            'target_id' => $publishedId,
        ]);

        $this->postJson('/internal/public-contents', [
            'title' => 'Duplikat Slug',
            'slug' => 'artikel-publik-' . $this->suffix,
            'content' => 'Duplikat',
        ])->assertStatus(422)->assertJsonValidationErrors(['slug']);
        $this->postJson('/internal/public-contents', [
            'title' => '',
            'slug' => '',
            'content' => '',
        ])->assertStatus(422)->assertJsonValidationErrors(['title', 'slug', 'content']);

        // Public website exposes only published content.
        $this->app['auth']->forgetGuards();
        auth()->logout();
        $publicList = $this->getJson('/public/contents')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.slug', 'artikel-publik-' . $this->suffix)
            ->assertJsonMissing(['slug' => 'artikel-draft-' . $this->suffix]);
        $this->assertSame('Artikel Publik ' . $this->suffix, $publicList->json('data.0.title'));
        $this->getJson('/public/contents/artikel-publik-' . $this->suffix)
            ->assertOk()
            ->assertJsonPath('data.title', 'Artikel Publik ' . $this->suffix);
        $this->getJson('/public/contents/artikel-draft-' . $this->suffix)->assertNotFound();
        $this->getJson('/internal/public-contents')->assertUnauthorized();

        // Internal listing and filtering.
        $this->actingAs($sekretaris);
        $this->getJson('/internal/public-contents')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/internal/public-contents?status=published')
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $publishedId);
        $this->getJson('/internal/public-contents?search=' . urlencode('Draft ' . $this->suffix))
            ->assertOk()->assertJsonPath('total', 1);
        $this->getJson("/internal/public-contents/{$draftId}")
            ->assertOk()->assertJsonPath('data.title', 'Artikel Draft ' . $this->suffix);

        // Updating slug/content and publishing draft.
        $this->putJson("/internal/public-contents/{$draftId}", [
            'title' => 'Artikel Draft Terbit ' . $this->suffix,
            'slug' => 'artikel-terbit-' . $this->suffix,
            'content' => 'Isi artikel sudah diterbitkan',
            'status' => 'published',
        ])->assertOk()
            ->assertJsonPath('message', 'Konten publik berhasil diperbarui.')
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.slug', 'artikel-terbit-' . $this->suffix);
        $this->assertDatabaseHas('public_contents', [
            'id' => $draftId,
            'status' => 'published',
            'slug' => 'artikel-terbit-' . $this->suffix,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'update',
            'module' => 'public_contents',
            'target_id' => $draftId,
        ]);

        $this->app['auth']->forgetGuards();
        auth()->logout();
        $this->getJson('/public/contents')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/public/contents/artikel-terbit-' . $this->suffix)
            ->assertOk()
            ->assertJsonPath('data.content', 'Isi artikel sudah diterbitkan');

        // Unpublishing hides the content again.
        $this->actingAs($sekretaris);
        $this->putJson("/internal/public-contents/{$publishedId}", ['status' => 'draft'])
            ->assertOk()->assertJsonPath('data.status', 'draft');
        $this->app['auth']->forgetGuards();
        auth()->logout();
        $this->getJson('/public/contents/artikel-publik-' . $this->suffix)->assertNotFound();
        $this->getJson('/public/contents')->assertOk()->assertJsonPath('meta.total', 1);

        // Ketua is read-only; guest denied internal; delete is audited.
        $this->actingAs($ketua);
        $this->getJson('/internal/public-contents')->assertOk();
        $this->getJson("/internal/public-contents/{$draftId}")->assertOk();
        $this->postJson('/internal/public-contents', [
            'title' => 'Ketua Dilarang',
            'slug' => 'ketua-dilarang-' . $this->suffix,
            'content' => 'Dilarang',
        ])->assertForbidden();
        $this->putJson("/internal/public-contents/{$draftId}", ['title' => 'Ketua Dilarang'])
            ->assertForbidden();
        $this->deleteJson("/internal/public-contents/{$draftId}")->assertForbidden();

        $this->actingAs($sekretaris);
        $this->deleteJson("/internal/public-contents/{$draftId}")
            ->assertOk()
            ->assertJsonPath('message', 'Konten publik dihapus.');
        $this->assertDatabaseMissing('public_contents', ['id' => $draftId]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete',
            'module' => 'public_contents',
            'target_id' => $draftId,
        ]);
    }

    public function test_dashboard_summary_and_audit_log_queries_are_consistent_on_mariadb(): void
    {
        $admins = $this->seedAdmins();
        $sekretaris = $admins['sekretaris'];
        $ketua = $admins['ketua'];

        Member::create([
            'nim' => 'NIM-DASH-' . $this->suffix,
            'full_name' => 'Anggota Dashboard ' . $this->suffix,
            'phone' => '081200009999',
            'generation' => 2026,
            'status' => 'active',
        ]);
        $program = WorkProgram::create([
            'title' => 'Proker Dashboard ' . $this->suffix,
            'period_year' => 2026,
            'status' => 'ongoing',
            'created_by' => $sekretaris->id,
        ]);
        Task::create(['work_program_id' => $program->id, 'title' => 'T1 ' . $this->suffix, 'status' => 'Selesai']);
        Task::create(['work_program_id' => $program->id, 'title' => 'T2 ' . $this->suffix, 'status' => 'Sedang Dikerjakan']);
        Task::create(['work_program_id' => $program->id, 'title' => 'T3 ' . $this->suffix, 'status' => 'Menunggu Verifikasi']);
        Task::create(['work_program_id' => $program->id, 'title' => 'T4 ' . $this->suffix, 'status' => 'Belum Dikerjakan']);
        Activity::create([
            'work_program_id' => $program->id,
            'title' => 'Kegiatan Dashboard ' . $this->suffix,
            'status' => 'planned',
            'created_by' => $sekretaris->id,
        ]);
        $incomeCategory = FinancialCategory::create(['name' => 'Kas ' . $this->suffix, 'type' => 'income']);
        $expenseCategory = FinancialCategory::create(['name' => 'Operasional ' . $this->suffix, 'type' => 'expense']);
        FinancialTransaction::create([
            'category_id' => $incomeCategory->id,
            'type' => 'income',
            'amount' => 1000000,
            'transaction_date' => '2026-12-10',
            'description' => 'Pemasukan dashboard',
            'created_by' => $sekretaris->id,
        ]);
        FinancialTransaction::create([
            'category_id' => $expenseCategory->id,
            'type' => 'expense',
            'amount' => 250000,
            'transaction_date' => '2026-12-11',
            'description' => 'Pengeluaran dashboard',
            'created_by' => $sekretaris->id,
        ]);

        foreach ([$ketua, $sekretaris] as $admin) {
            $this->actingAs($admin);
            $dashboard = $this->getJson('/internal/dashboard/summary')
                ->assertOk()
                ->assertJsonPath('data.members.active', 1)
                ->assertJsonPath('data.members.total', 1)
                ->assertJsonPath('data.work_programs.total', 1)
                ->assertJsonPath('data.tasks.total', 4)
                ->assertJsonPath('data.tasks.completed', 1)
                ->assertJsonPath('data.tasks.progress_percentage', 25)
                ->assertJsonPath('data.tasks.by_status.Selesai', 1)
                ->assertJsonPath('data.activities.total', 1)
                ->assertJsonPath('data.finance.total_income', 1000000)
                ->assertJsonPath('data.finance.total_expense', 250000)
                ->assertJsonPath('data.finance.balance', 750000);
            $this->assertStringNotContainsString('NIM-DASH-' . $this->suffix, $dashboard->getContent());
            $this->assertStringNotContainsString('081200009999', $dashboard->getContent());
        }

        // Create auditable actions through services/endpoints.
        $this->actingAs($sekretaris);
        $this->postJson('/internal/divisions', ['name' => 'Divisi Audit ' . $this->suffix])->assertCreated();
        $this->postJson('/internal/public-contents', [
            'title' => 'Konten Audit ' . $this->suffix,
            'slug' => 'konten-audit-' . $this->suffix,
            'content' => 'Isi audit',
        ])->assertCreated();

        $auditService = app(AuditLogService::class);
        $explicitLog = $auditService->record(
            $sekretaris,
            'manual_probe',
            'audit_probe',
            4242,
            ['before' => 'lama'],
            ['after' => 'baru']
        );

        $this->getJson('/internal/audit-logs')->assertOk();
        $this->assertSame(
            AuditLog::count(),
            (int) $this->getJson('/internal/audit-logs')->json('total')
        );
        $this->getJson('/internal/audit-logs?module=audit_probe')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $explicitLog->id);
        $this->getJson('/internal/audit-logs?action=create&module=public_contents')
            ->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/internal/audit-logs?admin_id=' . $sekretaris->id . '&module=audit_probe')
            ->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/internal/audit-logs?search=manual_probe')
            ->assertOk()->assertJsonPath('total', 1);
        $today = now()->toDateString();
        $this->getJson("/internal/audit-logs?date_from={$today}&date_to={$today}")
            ->assertOk()->assertJsonPath('total', AuditLog::count());
        $this->getJson('/internal/audit-logs?per_page=2')
            ->assertOk()->assertJsonPath('per_page', 2)->assertJsonCount(2, 'data');

        $this->getJson("/internal/audit-logs/{$explicitLog->id}")
            ->assertOk()
            ->assertJsonPath('data.action', 'manual_probe')
            ->assertJsonPath('data.module', 'audit_probe')
            ->assertJsonPath('data.target_id', 4242)
            ->assertJsonPath('data.role_name', 'sekretaris')
            ->assertJsonPath('data.admin.id', $sekretaris->id)
            ->assertJsonPath('data.old_values.before', 'lama')
            ->assertJsonPath('data.new_values.after', 'baru');
        $this->getJson('/internal/audit-logs/999999')->assertNotFound();

        // Audit log has no write endpoints and policies deny update/delete.
        $this->putJson("/internal/audit-logs/{$explicitLog->id}", ['action' => 'delete'])->assertStatus(405);
        $this->deleteJson("/internal/audit-logs/{$explicitLog->id}")->assertStatus(405);
        $this->postJson('/internal/audit-logs', [])->assertStatus(405);
        $this->assertFalse($sekretaris->can('update', $explicitLog));
        $this->assertFalse($sekretaris->can('delete', $explicitLog));

        // Ketua can read logs and dashboard; guest cannot.
        $this->actingAs($ketua);
        $this->getJson('/internal/audit-logs')->assertOk();
        $this->getJson("/internal/audit-logs/{$explicitLog->id}")->assertOk();
        $this->getJson('/internal/dashboard/summary')->assertOk();

        $this->app['auth']->forgetGuards();
        auth()->logout();
        $this->getJson('/internal/audit-logs')->assertUnauthorized();
        $this->getJson('/internal/dashboard/summary')->assertUnauthorized();
        $this->assertDatabaseHas('audit_logs', [
            'id' => $explicitLog->id,
            'action' => 'manual_probe',
            'module' => 'audit_probe',
        ]);
    }
}
