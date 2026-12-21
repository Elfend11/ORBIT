<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\FinancialAttachment;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\LpjDocument;
use App\Models\LpjFinancialItem;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class FinancialManagementTest extends TestCase
{
    use RefreshDatabase;

    private Admin $ketua;
    private Admin $sekretaris;
    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->ketua = Admin::create([
            'role_id' => Role::where('name', 'ketua')->firstOrFail()->id,
            'name' => 'Ketua',
            'email' => 'ketua.m9@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris',
            'email' => 'sekretaris.m9@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->activity = Activity::create(['title' => 'Rapat Kerja', 'status' => 'planned', 'is_public' => false]);
    }

    // ---------------- M9-01 CATEGORY ----------------

    public function test_sekretaris_can_create_income_and_expense_categories(): void
    {
        $this->actingAs($this->sekretaris);

        $this->postJson('/internal/finance/categories', ['name' => 'Dana Sponsor', 'type' => 'income'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Dana Sponsor')
            ->assertJsonPath('data.type', 'income');

        $this->postJson('/internal/finance/categories', ['name' => 'Konsumsi', 'type' => 'expense'])
            ->assertCreated()
            ->assertJsonPath('data.type', 'expense');

        $this->assertDatabaseCount('financial_categories', 2);
    }

    public function test_category_validation_and_duplicate_prevention(): void
    {
        $this->actingAs($this->sekretaris);

        $this->postJson('/internal/finance/categories', ['name' => '', 'type' => 'invalid'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'type']);

        $this->postJson('/internal/finance/categories', ['name' => 'Dana Sponsor', 'type' => 'income'])->assertCreated();
        // Same name with different type is allowed by DB unique(name,type)
        $this->postJson('/internal/finance/categories', ['name' => 'Dana Sponsor', 'type' => 'expense'])->assertCreated();
        // Exact duplicate is rejected
        $this->postJson('/internal/finance/categories', ['name' => 'Dana Sponsor', 'type' => 'income'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name_unique']);

        $this->assertDatabaseCount('financial_categories', 2);
    }

    public function test_category_can_be_updated_and_only_deleted_when_unused(): void
    {
        $this->actingAs($this->sekretaris);

        $income = FinancialCategory::create(['name' => 'Dana Sponsor', 'type' => 'income']);
        $expense = FinancialCategory::create(['name' => 'Konsumsi', 'type' => 'expense']);

        $this->putJson("/internal/finance/categories/{$income->id}", ['name' => 'Sponsor Kegiatan', 'type' => 'income'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Sponsor Kegiatan');

        $this->deleteJson("/internal/finance/categories/{$expense->id}")->assertOk();
        $this->assertDatabaseMissing('financial_categories', ['id' => $expense->id]);

        FinancialTransaction::create([
            'category_id' => $income->id,
            'type' => 'income',
            'amount' => 100000,
            'transaction_date' => '2026-12-01',
            'description' => 'Dana',
            'created_by' => $this->sekretaris->id,
        ]);

        $this->deleteJson("/internal/finance/categories/{$income->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Kategori tidak dapat dihapus karena sudah digunakan oleh transaksi.');
    }

    public function test_ketua_and_guest_category_access_rules(): void
    {
        $category = FinancialCategory::create(['name' => 'Dana Sponsor', 'type' => 'income']);

        $this->getJson('/internal/finance/categories')->assertUnauthorized();

        $this->actingAs($this->ketua);
        $this->getJson('/internal/finance/categories')->assertOk();
        $this->postJson('/internal/finance/categories', [])->assertForbidden();
        $this->putJson("/internal/finance/categories/{$category->id}", [])->assertForbidden();
        $this->deleteJson("/internal/finance/categories/{$category->id}")->assertForbidden();
    }

    // ---------------- M9-02 TRANSACTION ----------------

    public function test_sekretaris_can_create_income_and_expense_transactions(): void
    {
        $this->actingAs($this->sekretaris);
        $income = FinancialCategory::create(['name' => 'Dana Sponsor', 'type' => 'income']);
        $expense = FinancialCategory::create(['name' => 'Konsumsi', 'type' => 'expense']);

        $incomeRes = $this->postJson('/internal/finance/transactions', [
            'category_id' => $income->id,
            'activity_id' => $this->activity->id,
            'type' => 'income',
            'amount' => 1500000,
            'transaction_date' => '2026-12-01',
            'description' => 'Dana sponsor kegiatan',
            'notes' => 'Transfer bank',
        ]);
        $incomeRes->assertCreated()->assertJsonPath('data.amount', '1500000.00');
        $incomeId = $incomeRes->json('data.id');

        $expenseRes = $this->postJson('/internal/finance/transactions', [
            'category_id' => $expense->id,
            'type' => 'expense',
            'amount' => 500000,
            'transaction_date' => '2026-12-02',
            'description' => 'Konsumsi rapat',
        ]);
        $expenseRes->assertCreated()->assertJsonPath('data.type', 'expense');

        $this->assertDatabaseHas('financial_transactions', [
            'id' => $incomeId,
            'created_by' => $this->sekretaris->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'create',
            'module' => 'financial_transactions',
            'target_id' => $incomeId,
        ]);
    }

    public function test_transaction_validation_amount_type_date_and_category_match(): void
    {
        $this->actingAs($this->sekretaris);
        $income = FinancialCategory::create(['name' => 'Dana Sponsor', 'type' => 'income']);
        $expense = FinancialCategory::create(['name' => 'Konsumsi', 'type' => 'expense']);

        $base = [
            'category_id' => $income->id,
            'type' => 'income',
            'amount' => 1000,
            'transaction_date' => '2026-12-01',
            'description' => 'Dana',
        ];

        $this->postJson('/internal/finance/transactions', [...$base, 'amount' => 0])
            ->assertStatus(422)->assertJsonValidationErrors(['amount']);
        $this->postJson('/internal/finance/transactions', [...$base, 'amount' => -5])
            ->assertStatus(422)->assertJsonValidationErrors(['amount']);
        $this->postJson('/internal/finance/transactions', [...$base, 'type' => 'invalid'])
            ->assertStatus(422)->assertJsonValidationErrors(['type']);
        $this->postJson('/internal/finance/transactions', [...$base, 'transaction_date' => '01-12-2026'])
            ->assertStatus(422)->assertJsonValidationErrors(['transaction_date']);
        $this->postJson('/internal/finance/transactions', [...$base, 'description' => ''])
            ->assertStatus(422)->assertJsonValidationErrors(['description']);
        $this->postJson('/internal/finance/transactions', [...$base, 'category_id' => $expense->id])
            ->assertStatus(422)->assertJsonValidationErrors(['category_id']);

        $this->assertDatabaseCount('financial_transactions', 0);
    }

    public function test_transaction_list_detail_update_delete_and_filters(): void
    {
        $this->actingAs($this->sekretaris);
        $income = FinancialCategory::create(['name' => 'Dana Sponsor', 'type' => 'income']);
        $expense = FinancialCategory::create(['name' => 'Konsumsi', 'type' => 'expense']);

        $t1 = $this->postJson('/internal/finance/transactions', [
            'category_id' => $income->id, 'type' => 'income', 'amount' => 1000,
            'transaction_date' => '2026-12-01', 'description' => 'Sponsor A',
        ])->assertCreated()->json('data.id');

        $this->postJson('/internal/finance/transactions', [
            'category_id' => $expense->id, 'type' => 'expense', 'amount' => 300,
            'transaction_date' => '2026-12-05', 'description' => 'Konsumsi B', 'activity_id' => $this->activity->id,
        ])->assertCreated();

        $this->postJson('/internal/finance/transactions', [
            'category_id' => $income->id, 'type' => 'income', 'amount' => 500,
            'transaction_date' => '2026-11-20', 'description' => 'Sponsor C',
        ])->assertCreated();

        $this->getJson('/internal/finance/transactions')->assertOk()->assertJsonPath('total', 3);
        $this->getJson('/internal/finance/transactions?type=income')->assertOk()->assertJsonPath('total', 2);
        $this->getJson("/internal/finance/transactions?category_id={$expense->id}")->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/internal/finance/transactions?date_from=2026-12-01&date_to=2026-12-31')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/internal/finance/transactions?search=Konsumsi')->assertOk()->assertJsonPath('total', 1);

        $this->getJson("/internal/finance/transactions/{$t1}")
            ->assertOk()
            ->assertJsonPath('data.description', 'Sponsor A');

        $this->putJson("/internal/finance/transactions/{$t1}", [
            'amount' => 1250.50,
            'description' => 'Sponsor A (revisi)',
        ])->assertOk()
            ->assertJsonPath('data.amount', '1250.50')
            ->assertJsonPath('data.description', 'Sponsor A (revisi)');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'update',
            'module' => 'financial_transactions',
            'target_id' => $t1,
        ]);

        $this->deleteJson("/internal/finance/transactions/{$t1}")->assertOk();
        $this->assertDatabaseMissing('financial_transactions', ['id' => $t1]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete',
            'module' => 'financial_transactions',
            'target_id' => $t1,
        ]);
    }

    public function test_guest_and_ketua_transaction_access_rules(): void
    {
        $category = FinancialCategory::create(['name' => 'Dana Sponsor', 'type' => 'income']);
        $transaction = FinancialTransaction::create([
            'category_id' => $category->id, 'type' => 'income', 'amount' => 1000,
            'transaction_date' => '2026-12-01', 'description' => 'Dana', 'created_by' => $this->sekretaris->id,
        ]);

        $this->getJson('/internal/finance/transactions')->assertUnauthorized();
        $this->getJson('/internal/finance/summary')->assertUnauthorized();

        $this->actingAs($this->ketua);
        $this->getJson('/internal/finance/transactions')->assertOk();
        $this->getJson("/internal/finance/transactions/{$transaction->id}")->assertOk();
        $this->postJson('/internal/finance/transactions', [])->assertForbidden();
        $this->putJson("/internal/finance/transactions/{$transaction->id}", [])->assertForbidden();
        $this->deleteJson("/internal/finance/transactions/{$transaction->id}")->assertForbidden();
    }

    // ---------------- M9-03 ATTACHMENT ----------------

    public function test_attachment_upload_private_storage_download_replace_delete_and_audit(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);
        $category = FinancialCategory::create(['name' => 'Dana Sponsor', 'type' => 'income']);
        $transaction = FinancialTransaction::create([
            'category_id' => $category->id, 'type' => 'income', 'amount' => 1000,
            'transaction_date' => '2026-12-01', 'description' => 'Dana', 'created_by' => $this->sekretaris->id,
        ]);

        $upload = $this->post("/internal/finance/transactions/{$transaction->id}/attachments", [
            'attachment' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json']);
        $upload->assertCreated()->assertJsonPath('data.original_filename', 'bukti.pdf');
        $attachmentId = $upload->json('data.id');

        $attachment = FinancialAttachment::findOrFail($attachmentId);
        Storage::disk('local')->assertExists($attachment->file_path);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'upload_attachment',
            'module' => 'financial_attachments',
            'target_id' => $attachmentId,
        ]);

        // Replace: upload new then delete old
        $newUpload = $this->post("/internal/finance/transactions/{$transaction->id}/attachments", [
            'attachment' => UploadedFile::fake()->create('bukti-baru.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $newId = $newUpload->json('data.id');

        $newAttachment = FinancialAttachment::findOrFail($newId);
        Storage::disk('local')->assertExists($newAttachment->file_path);

        $this->deleteJson("/internal/finance/attachments/{$attachmentId}")->assertOk();
        Storage::disk('local')->assertMissing($attachment->file_path);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete_attachment',
            'module' => 'financial_attachments',
            'target_id' => $attachmentId,
        ]);

        // Authorized download
        $this->get("/internal/finance/attachments/{$newId}/download")->assertOk();
    }

    public function test_attachment_validation_and_authorization(): void
    {
        Storage::fake('local');
        $category = FinancialCategory::create(['name' => 'Dana Sponsor', 'type' => 'income']);
        $transaction = FinancialTransaction::create([
            'category_id' => $category->id, 'type' => 'income', 'amount' => 1000,
            'transaction_date' => '2026-12-01', 'description' => 'Dana', 'created_by' => $this->sekretaris->id,
        ]);

        $this->actingAs($this->sekretaris);
        $this->post("/internal/finance/transactions/{$transaction->id}/attachments", [
            'attachment' => UploadedFile::fake()->create('bukti.exe', 10, 'application/octet-stream'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(['attachment']);

        $this->post("/internal/finance/transactions/{$transaction->id}/attachments", [
            'attachment' => UploadedFile::fake()->create('bukti.pdf', 12000, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(['attachment']);

        $attachment = FinancialAttachment::create([
            'transaction_id' => $transaction->id,
            'original_filename' => 'bukti.pdf',
            'file_path' => 'finance/test/bukti.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
        ]);
        Storage::disk('local')->put('finance/test/bukti.pdf', 'pdf');

        $this->actingAs($this->ketua);
        $this->get("/internal/finance/attachments/{$attachment->id}/download")->assertOk();
        $this->post("/internal/finance/transactions/{$transaction->id}/attachments", [], ['Accept' => 'application/json'])->assertForbidden();
        $this->deleteJson("/internal/finance/attachments/{$attachment->id}")->assertForbidden();

        auth()->logout();
        $this->getJson("/internal/finance/attachments/{$attachment->id}/download")->assertUnauthorized();
    }

    // ---------------- M9-04 SUMMARY ----------------

    public function test_summary_income_expense_balance_counts_and_empty_state(): void
    {
        $this->actingAs($this->ketua);
        $this->getJson('/internal/finance/summary')
            ->assertOk()
            ->assertJsonPath('total_income', 0)
            ->assertJsonPath('total_expense', 0)
            ->assertJsonPath('balance', 0)
            ->assertJsonPath('transactions_count', 0);

        $this->actingAs($this->sekretaris);
        $income = FinancialCategory::create(['name' => 'Dana Sponsor', 'type' => 'income']);
        $expense = FinancialCategory::create(['name' => 'Konsumsi', 'type' => 'expense']);

        $this->postJson('/internal/finance/transactions', [
            'category_id' => $income->id, 'type' => 'income', 'amount' => 1000,
            'transaction_date' => '2026-12-01', 'description' => 'Sponsor',
        ])->assertCreated();
        $this->postJson('/internal/finance/transactions', [
            'category_id' => $income->id, 'type' => 'income', 'amount' => 500,
            'transaction_date' => '2026-12-10', 'description' => 'Donasi',
        ])->assertCreated();
        $this->postJson('/internal/finance/transactions', [
            'category_id' => $expense->id, 'type' => 'expense', 'amount' => 300,
            'transaction_date' => '2026-12-05', 'description' => 'Konsumsi',
        ])->assertCreated();

        $this->getJson('/internal/finance/summary')
            ->assertOk()
            ->assertJsonPath('total_income', 1500)
            ->assertJsonPath('total_expense', 300)
            ->assertJsonPath('balance', 1200)
            ->assertJsonPath('income_count', 2)
            ->assertJsonPath('expense_count', 1)
            ->assertJsonPath('transactions_count', 3);

        $this->getJson('/internal/finance/summary?date_from=2026-12-01&date_to=2026-12-06')
            ->assertOk()
            ->assertJsonPath('total_income', 1000)
            ->assertJsonPath('total_expense', 300)
            ->assertJsonPath('balance', 700);
    }

    public function test_dashboard_summary_uses_finance_service_values(): void
    {
        $this->actingAs($this->sekretaris);
        $income = FinancialCategory::create(['name' => 'Dana Sponsor', 'type' => 'income']);
        $expense = FinancialCategory::create(['name' => 'Konsumsi', 'type' => 'expense']);

        $this->postJson('/internal/finance/transactions', [
            'category_id' => $income->id, 'type' => 'income', 'amount' => 2000,
            'transaction_date' => '2026-12-01', 'description' => 'Sponsor',
        ])->assertCreated();
        $this->postJson('/internal/finance/transactions', [
            'category_id' => $expense->id, 'type' => 'expense', 'amount' => 450,
            'transaction_date' => '2026-12-02', 'description' => 'Konsumsi',
        ])->assertCreated();

        $this->getJson('/internal/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.finance.total_income', 2000)
            ->assertJsonPath('data.finance.total_expense', 450)
            ->assertJsonPath('data.finance.balance', 1550);
    }

    // ---------------- LPJ SEPARATION ----------------

    public function test_lpj_extraction_review_and_verification_do_not_create_financial_transactions(): void
    {
        Storage::fake('local');
        $this->actingAs($this->sekretaris);

        $doc = LpjDocument::create([
            'activity_id' => $this->activity->id,
            'original_filename' => 'lpj.docx',
            'file_path' => 'lpj/test/lpj.docx',
            'file_type' => 'docx',
            'file_size' => 100,
            'verification_status' => 'uploaded',
            'uploaded_by' => $this->sekretaris->id,
        ]);
        Storage::disk('local')->put('lpj/test/lpj.docx', $this->makeDocxBinary('LPJ'));

        $this->assertDatabaseCount('financial_transactions', 0);

        $extract = $this->postJson("/internal/lpj-documents/{$doc->id}/extract");
        if ($extract->status() !== 200) {
            $extract->assertStatus(422); // parser failure still must not create transactions
        }

        $this->assertDatabaseCount('financial_transactions', 0);

        $extractionId = $doc->fresh()->extraction?->id;
        if ($extractionId) {
            $this->putJson("/internal/lpj-documents/{$doc->id}/extraction", [
                'activity_title' => 'Rapat Kerja',
                'financial_items' => [
                    ['type' => 'income', 'description' => 'Dana sponsor LPJ', 'amount' => 999999],
                ],
            ])->assertOk();
            $this->postJson("/internal/lpj-documents/{$doc->id}/verify")->assertOk();
        }

        $this->assertDatabaseCount('financial_transactions', 0);
        $this->assertDatabaseHas('lpj_financial_items', [
            'lpj_extraction_id' => $extractionId,
            'description' => 'Dana sponsor LPJ',
        ]);
        $this->assertSame(0, FinancialTransaction::where('description', 'like', '%LPJ%')->count());
        $this->assertTrue(LpjFinancialItem::where('description', 'Dana sponsor LPJ')->exists());
    }

    private function makeDocxBinary(string $text): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'lpj');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $xml = '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>' . htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</w:t></w:r></w:p></w:body></w:document>';
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();
        $content = file_get_contents($tmp);
        unlink($tmp);

        return $content === false ? '' : $content;
    }

    public function test_cannot_change_category_type_when_used_by_transactions(): void
    {
        $this->actingAs($this->sekretaris);

        $category = FinancialCategory::create([
            'name' => 'Iuran Anggota',
            'type' => 'income',
        ]);

        FinancialTransaction::create([
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 100000,
            'transaction_date' => '2026-06-01',
            'description' => 'Iuran Juni',
            'created_by' => $this->sekretaris->id,
        ]);

        $this->putJson("/internal/finance/categories/{$category->id}", [
            'name' => 'Iuran Anggota',
            'type' => 'expense',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('financial_categories', [
            'id' => $category->id,
            'type' => 'income',
        ]);
    }

    public function test_unused_category_type_can_change_and_used_category_change_returns_422_message(): void
    {
        $this->actingAs($this->sekretaris);

        $unused = FinancialCategory::create(['name' => 'Kategori Belum Dipakai', 'type' => 'income']);
        $this->putJson("/internal/finance/categories/{$unused->id}", [
            'name' => 'Kategori Belum Dipakai',
            'type' => 'expense',
        ])->assertOk()->assertJsonPath('data.type', 'expense');

        $this->assertDatabaseHas('financial_categories', [
            'id' => $unused->id,
            'type' => 'expense',
        ]);

        $used = FinancialCategory::create(['name' => 'Kategori Sudah Dipakai', 'type' => 'income']);
        FinancialTransaction::create([
            'category_id' => $used->id,
            'type' => 'income',
            'amount' => 50000,
            'transaction_date' => '2026-12-01',
            'description' => 'Transaksi kategori terpakai',
            'created_by' => $this->sekretaris->id,
        ]);

        $this->putJson("/internal/finance/categories/{$used->id}", [
            'name' => 'Kategori Sudah Dipakai',
            'type' => 'expense',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Tipe kategori tidak dapat diubah karena sudah digunakan oleh transaksi yang ada.');

        $this->assertDatabaseHas('financial_categories', [
            'id' => $used->id,
            'type' => 'income',
        ]);
    }

    public function test_transaction_creation_maps_category_type_race_to_422(): void
    {
        $this->actingAs($this->sekretaris);
        $category = FinancialCategory::create(['name' => 'Kategori Race Store', 'type' => 'income']);

        $mutated = false;
        FinancialCategory::retrieved(function (FinancialCategory $retrieved) use (&$mutated): void {
            if (! $mutated) {
                $mutated = true;
                FinancialCategory::withoutEvents(function () use ($retrieved): void {
                    FinancialCategory::query()->whereKey($retrieved->id)->update(['type' => 'expense']);
                });
            }
        });

        try {
            $this->postJson('/internal/finance/transactions', [
                'category_id' => $category->id,
                'type' => 'income',
                'amount' => 25000,
                'transaction_date' => '2026-12-01',
                'description' => 'Race kategori saat create',
            ])->assertStatus(422)
                ->assertJsonPath('message', 'Kategori tidak sesuai dengan jenis transaksi.');
        } finally {
            FinancialCategory::flushEventListeners();
        }

        $this->assertTrue($mutated);
        $this->assertDatabaseCount('financial_transactions', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseHas('financial_categories', [
            'id' => $category->id,
            'type' => 'expense',
        ]);
    }

    public function test_transaction_update_maps_category_type_race_to_422(): void
    {
        $this->actingAs($this->sekretaris);
        $category = FinancialCategory::create(['name' => 'Kategori Race Update', 'type' => 'income']);
        $transaction = FinancialTransaction::create([
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 30000,
            'transaction_date' => '2026-12-01',
            'description' => 'Deskripsi awal',
            'created_by' => $this->sekretaris->id,
        ]);

        $mutated = false;
        FinancialCategory::retrieved(function (FinancialCategory $retrieved) use (&$mutated): void {
            if (! $mutated) {
                $mutated = true;
                FinancialCategory::withoutEvents(function () use ($retrieved): void {
                    FinancialCategory::query()->whereKey($retrieved->id)->update(['type' => 'expense']);
                });
            }
        });

        try {
            $this->putJson("/internal/finance/transactions/{$transaction->id}", [
                'description' => 'Deskripsi setelah race',
            ])->assertStatus(422)
                ->assertJsonPath('message', 'Kategori tidak sesuai dengan jenis transaksi.');
        } finally {
            FinancialCategory::flushEventListeners();
        }

        $this->assertTrue($mutated);
        $this->assertDatabaseHas('financial_transactions', [
            'id' => $transaction->id,
            'description' => 'Deskripsi awal',
        ]);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseHas('financial_categories', [
            'id' => $category->id,
            'type' => 'expense',
        ]);
    }
}
