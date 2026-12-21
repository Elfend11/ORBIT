<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\FinancialAttachment;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Support\PrivateFile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FinanceService
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function listCategories(array $filters = []): LengthAwarePaginator
    {
        return FinancialCategory::query()
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('type', $type))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $q->where('name', 'like', '%' . $search . '%');
            })
            ->withCount('transactions')
            ->orderBy('type')
            ->orderBy('name')
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    public function createCategory(array $data, Admin $admin): FinancialCategory
    {
        return DB::transaction(function () use ($data, $admin) {
            $category = FinancialCategory::create($data);

            $this->auditLogService->record(
                $admin,
                'create',
                'financial_categories',
                $category->id,
                null,
                $category->toArray()
            );

            return $category;
        });
    }

    public function updateCategory(FinancialCategory $category, array $data, Admin $admin): FinancialCategory
    {
        return DB::transaction(function () use ($category, $data, $admin) {
            $locked = FinancialCategory::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();

            if (isset($data['type']) && $data['type'] !== $locked->type && $locked->transactions()->exists()) {
                throw new RuntimeException('Tipe kategori tidak dapat diubah karena sudah digunakan oleh transaksi yang ada.');
            }

            $old = $locked->toArray();
            $locked->update($data);

            $this->auditLogService->record(
                $admin,
                'update',
                'financial_categories',
                $locked->id,
                $old,
                $locked->fresh()->toArray()
            );

            return $locked->fresh();
        });
    }

    public function deleteCategory(FinancialCategory $category, Admin $admin): void
    {
        DB::transaction(function () use ($category, $admin) {
            $locked = FinancialCategory::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();

            if ($locked->transactions()->exists()) {
                throw new RuntimeException('Kategori tidak dapat dihapus karena sudah digunakan oleh transaksi.');
            }

            $old = $locked->toArray();
            $locked->delete();

            $this->auditLogService->record(
                $admin,
                'delete',
                'financial_categories',
                $old['id'],
                $old,
                null
            );
        });
    }

    public function listTransactions(array $filters = []): LengthAwarePaginator
    {
        return FinancialTransaction::query()
            ->with(['category:id,name,type', 'activity:id,title', 'creator:id,name'])
            ->withCount('attachments')
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('type', $type))
            ->when($filters['category_id'] ?? null, fn (Builder $q, $categoryId) => $q->where('category_id', $categoryId))
            ->when($filters['activity_id'] ?? null, fn (Builder $q, $activityId) => $q->where('activity_id', $activityId))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $dateFrom) => $q->whereDate('transaction_date', '>=', $dateFrom))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $dateTo) => $q->whereDate('transaction_date', '<=', $dateTo))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $q->where(function (Builder $inner) use ($search) {
                    $inner->where('description', 'like', '%' . $search . '%')
                        ->orWhere('notes', 'like', '%' . $search . '%');
                });
            })
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    public function createTransaction(array $data, Admin $admin): FinancialTransaction
    {
        return DB::transaction(function () use ($data, $admin) {
            $this->assertCategoryMatchesType((int) $data['category_id'], $data['type'], true);

            $transaction = FinancialTransaction::create([
                ...$data,
                'created_by' => $admin->id,
            ]);

            $this->auditLogService->record(
                $admin,
                'create',
                'financial_transactions',
                $transaction->id,
                null,
                $transaction->toArray()
            );

            return $transaction->load(['category:id,name,type', 'activity:id,title', 'creator:id,name', 'attachments']);
        });
    }

    public function updateTransaction(FinancialTransaction $transaction, array $data, Admin $admin): FinancialTransaction
    {
        return DB::transaction(function () use ($transaction, $data, $admin) {
            $locked = FinancialTransaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            $type = $data['type'] ?? $locked->type;
            $categoryId = (int) ($data['category_id'] ?? $locked->category_id);
            $this->assertCategoryMatchesType($categoryId, $type, true);

            $old = $locked->toArray();
            $locked->update($data);

            $this->auditLogService->record(
                $admin,
                'update',
                'financial_transactions',
                $locked->id,
                $old,
                $locked->fresh()->toArray()
            );

            return $locked->fresh(['category:id,name,type', 'activity:id,title', 'creator:id,name', 'attachments']);
        });
    }

    public function deleteTransaction(FinancialTransaction $transaction, Admin $admin): void
    {
        $transaction->loadMissing('attachments');
        $attachmentPaths = $transaction->attachments->pluck('file_path')->all();

        DB::transaction(function () use ($transaction, $admin) {
            $old = $transaction->toArray();
            $transaction->delete(); // cascades attachment rows

            $this->auditLogService->record(
                $admin,
                'delete',
                'financial_transactions',
                $old['id'],
                $old,
                null
            );
        });

        $this->deleteStorageFiles($attachmentPaths);
    }

    public function storeAttachment(FinancialTransaction $transaction, UploadedFile $file, Admin $admin): FinancialAttachment
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = PrivateFile::storeUploadedFile($file, 'finance', $extension);

        try {
            return DB::transaction(function () use ($transaction, $file, $admin, $path) {
                $attachment = $transaction->attachments()->create([
                    'original_filename' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'mime_type' => (string) $file->getMimeType(),
                    'file_size' => $file->getSize(),
                ]);

                $this->auditLogService->record(
                    $admin,
                    'upload_attachment',
                    'financial_attachments',
                    $attachment->id,
                    null,
                    [
                        'transaction_id' => $transaction->id,
                        'original_filename' => $attachment->original_filename,
                        'file_path' => $attachment->file_path,
                        'mime_type' => $attachment->mime_type,
                        'file_size' => $attachment->file_size,
                    ]
                );

                return $attachment;
            });
        } catch (\Throwable $e) {
            PrivateFile::delete($path, 'finance');
            throw $e;
        }
    }

    public function deleteAttachment(FinancialAttachment $attachment, Admin $admin): void
    {
        $path = $attachment->file_path;

        DB::transaction(function () use ($attachment, $admin) {
            $old = $attachment->toArray();
            $transactionId = $attachment->transaction_id;
            $attachment->delete();

            $this->auditLogService->record(
                $admin,
                'delete_attachment',
                'financial_attachments',
                $old['id'],
                $old,
                ['transaction_id' => $transactionId]
            );
        });

        $this->deleteStorageFiles([$path]);
    }

    public function attachmentDownloadPath(FinancialAttachment $attachment): string
    {
        $path = PrivateFile::path($attachment->file_path);
        if (! is_file($path)) {
            throw new RuntimeException('File lampiran tidak ditemukan di penyimpanan.');
        }

        return $path;
    }

    public function summary(array $filters = []): array
    {
        $base = FinancialTransaction::query()
            ->when($filters['date_from'] ?? null, fn (Builder $q, $dateFrom) => $q->whereDate('transaction_date', '>=', $dateFrom))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $dateTo) => $q->whereDate('transaction_date', '<=', $dateTo))
            ->when($filters['category_id'] ?? null, fn (Builder $q, $categoryId) => $q->where('category_id', $categoryId))
            ->when($filters['activity_id'] ?? null, fn (Builder $q, $activityId) => $q->where('activity_id', $activityId));

        $totals = (clone $base)
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) as total_income")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) as total_expense")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN 1 ELSE 0 END), 0) as income_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN 1 ELSE 0 END), 0) as expense_count")
            ->first();

        $totalIncome = round((float) ($totals->total_income ?? 0), 2);
        $totalExpense = round((float) ($totals->total_expense ?? 0), 2);

        $byCategory = (clone $base)
            ->selectRaw('category_id, type, COUNT(*) as transactions_count, COALESCE(SUM(amount), 0) as total_amount')
            ->groupBy('category_id', 'type')
            ->with('category:id,name,type')
            ->orderBy('type')
            ->get()
            ->map(fn ($row) => [
                'category_id' => $row->category_id,
                'category_name' => $row->category?->name,
                'type' => $row->type,
                'transactions_count' => (int) $row->transactions_count,
                'total_amount' => round((float) $row->total_amount, 2),
            ])
            ->values();

        $driver = DB::connection()->getDriverName();
        $periodExpression = $driver === 'sqlite'
            ? "strftime('%Y-%m', transaction_date) as period"
            : "DATE_FORMAT(transaction_date, '%Y-%m') as period";

        $byPeriod = (clone $base)
            ->selectRaw($periodExpression)
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) as total_income")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) as total_expense")
            ->selectRaw('COUNT(*) as transactions_count')
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->map(fn ($row) => [
                'period' => $row->period,
                'total_income' => round((float) $row->total_income, 2),
                'total_expense' => round((float) $row->total_expense, 2),
                'balance' => round((float) $row->total_income - (float) $row->total_expense, 2),
                'transactions_count' => (int) $row->transactions_count,
            ])
            ->values();

        return [
            'total_income' => $totalIncome,
            'total_expense' => $totalExpense,
            'balance' => round($totalIncome - $totalExpense, 2),
            'income_count' => (int) ($totals->income_count ?? 0),
            'expense_count' => (int) ($totals->expense_count ?? 0),
            'transactions_count' => (int) ($totals->income_count ?? 0) + (int) ($totals->expense_count ?? 0),
            'by_category' => $byCategory,
            'by_period' => $byPeriod,
            'filters' => [
                'date_from' => $filters['date_from'] ?? null,
                'date_to' => $filters['date_to'] ?? null,
                'category_id' => isset($filters['category_id']) ? (int) $filters['category_id'] : null,
                'activity_id' => isset($filters['activity_id']) ? (int) $filters['activity_id'] : null,
            ],
        ];
    }

    private function assertCategoryMatchesType(int $categoryId, string $type, bool $lock = false): void
    {
        $query = FinancialCategory::query()->whereKey($categoryId);
        if ($lock) {
            $query->lockForUpdate();
        }

        $category = $query->first();
        if (! $category) {
            throw new RuntimeException('Kategori keuangan tidak ditemukan.');
        }

        if ($category->type !== $type) {
            throw new RuntimeException('Kategori tidak sesuai dengan jenis transaksi.');
        }
    }

    /**
     * @param array<int, string> $paths
     */
    private function deleteStorageFiles(array $paths): void
    {
        foreach ($paths as $path) {
            if ($path) {
                PrivateFile::delete($path, 'finance');
            }
        }
    }
}
