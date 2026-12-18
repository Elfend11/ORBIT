<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\Role;
use App\Services\FinanceService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class FinanceServiceTest extends TestCase
{
    use RefreshDatabase;

    private FinanceService $service;
    private Admin $admin;
    private FinancialCategory $income;
    private FinancialCategory $expense;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->service = $this->app->make(FinanceService::class);
        $this->admin = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris',
            'email' => 'finance.unit@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $this->income = FinancialCategory::create(['name' => 'Sponsor', 'type' => 'income']);
        $this->expense = FinancialCategory::create(['name' => 'Konsumsi', 'type' => 'expense']);
    }

    private function transaction(string $type, int $categoryId, float $amount, string $date): void
    {
        FinancialTransaction::create([
            'category_id' => $categoryId,
            'type' => $type,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => 'Transaksi unit',
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_summary_uses_income_minus_expense_formula(): void
    {
        $this->transaction('income', $this->income->id, 1500000, '2026-01-10');
        $this->transaction('income', $this->income->id, 500000, '2026-02-10');
        $this->transaction('expense', $this->expense->id, 750000, '2026-01-15');

        $summary = $this->service->summary();

        $this->assertSame(2000000.0, $summary['total_income']);
        $this->assertSame(750000.0, $summary['total_expense']);
        $this->assertSame(1250000.0, $summary['balance']);
        $this->assertSame(2, $summary['income_count']);
        $this->assertSame(1, $summary['expense_count']);
        $this->assertSame(3, $summary['transactions_count']);
    }

    public function test_summary_groups_by_category_and_period_and_handles_empty_database(): void
    {
        $empty = $this->service->summary();
        $this->assertSame(0.0, $empty['balance']);
        $this->assertSame([], $empty['by_category']->all());
        $this->assertSame([], $empty['by_period']->all());

        $this->transaction('income', $this->income->id, 100000, '2026-01-10');
        $this->transaction('expense', $this->expense->id, 25000, '2026-01-20');
        $this->transaction('income', $this->income->id, 50000, '2026-02-05');

        $summary = $this->service->summary();

        $this->assertSame('2026-01', $summary['by_period']->first()['period']);
        $this->assertSame(75000.0, $summary['by_period']->first()['balance']);
        $this->assertSame('2026-02', $summary['by_period']->last()['period']);

        $incomeCategory = $summary['by_category']->firstWhere('type', 'income');
        $expenseCategory = $summary['by_category']->firstWhere('type', 'expense');
        $this->assertSame('Sponsor', $incomeCategory['category_name']);
        $this->assertSame(2, $incomeCategory['transactions_count']);
        $this->assertSame(150000.0, $incomeCategory['total_amount']);
        $this->assertSame('Konsumsi', $expenseCategory['category_name']);
        $this->assertSame(1, $expenseCategory['transactions_count']);

        $filtered = $this->service->summary(['date_from' => '2026-02-01', 'date_to' => '2026-02-28']);
        $this->assertSame(50000.0, $filtered['total_income']);
        $this->assertSame(0.0, $filtered['total_expense']);
    }

    public function test_category_type_mismatch_is_rejected(): void
    {
        try {
            $this->service->createTransaction([
                'category_id' => $this->expense->id,
                'type' => 'income',
                'amount' => 10000,
                'transaction_date' => '2026-01-01',
                'description' => 'Salah kategori',
            ], $this->admin);
            $this->fail('Category/type mismatch should be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Kategori', $e->getMessage());
        }

        $this->assertDatabaseCount('financial_transactions', 0);
    }

    public function test_transaction_list_filters_and_pagination(): void
    {
        $this->transaction('income', $this->income->id, 10000, '2026-01-01');
        $this->transaction('expense', $this->expense->id, 5000, '2026-02-01');

        $result = $this->service->listTransactions(['type' => 'expense']);
        $this->assertSame(1, $result->total());
        $this->assertSame('expense', $result->first()->type);

        $paged = $this->service->listTransactions(['per_page' => 1]);
        $this->assertSame(2, $paged->total());
        $this->assertCount(1, $paged->items());
    }
}
