<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\AttachmentRequest;
use App\Http\Requests\Finance\CategoryFilterRequest;
use App\Http\Requests\Finance\CategoryRequest;
use App\Http\Requests\Finance\SummaryFilterRequest;
use App\Http\Requests\Finance\TransactionFilterRequest;
use App\Http\Requests\Finance\TransactionRequest;
use App\Models\FinancialAttachment;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Services\FinanceService;
use App\Support\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FinanceController extends Controller
{
    public function __construct(private readonly FinanceService $financeService)
    {
    }

    public function categories(CategoryFilterRequest $request): JsonResponse
    {
        $this->authorize('viewAny', FinancialCategory::class);

        $filters = $request->validated();

        return response()->json($this->financeService->listCategories([
            'type' => $filters['type'] ?? null,
            'search' => $filters['search'] ?? null,
            'per_page' => $filters['per_page'] ?? 15,
        ]));
    }

    public function storeCategory(CategoryRequest $request): JsonResponse
    {
        $this->authorize('create', FinancialCategory::class);

        $category = $this->financeService->createCategory(
            $request->safe()->only(['name', 'type', 'description']),
            $request->user()
        );

        return response()->json(['data' => $category], 201);
    }

    public function updateCategory(CategoryRequest $request, FinancialCategory $financialCategory): JsonResponse
    {
        $this->authorize('update', $financialCategory);

        try {
            $category = $this->financeService->updateCategory(
                $financialCategory,
                $request->safe()->only(['name', 'type', 'description']),
                $request->user()
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $category]);
    }

    public function destroyCategory(Request $request, FinancialCategory $financialCategory): JsonResponse
    {
        $this->authorize('delete', $financialCategory);

        try {
            $this->financeService->deleteCategory($financialCategory, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Kategori keuangan dihapus.']);
    }

    public function transactions(TransactionFilterRequest $request): JsonResponse
    {
        $this->authorize('viewAny', FinancialTransaction::class);

        $filters = $request->validated();

        return response()->json($this->financeService->listTransactions([
            'type' => $filters['type'] ?? null,
            'category_id' => $filters['category_id'] ?? null,
            'activity_id' => $filters['activity_id'] ?? null,
            'date_from' => $filters['date_from'] ?? null,
            'date_to' => $filters['date_to'] ?? null,
            'search' => $filters['search'] ?? null,
            'per_page' => $filters['per_page'] ?? 15,
        ]));
    }

    public function storeTransaction(TransactionRequest $request): JsonResponse
    {
        $this->authorize('create', FinancialTransaction::class);

        try {
            $transaction = $this->financeService->createTransaction($request->safe()->all(), $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Transaksi keuangan berhasil dicatat.',
            'data' => $transaction,
        ], 201);
    }

    public function showTransaction(FinancialTransaction $financialTransaction): JsonResponse
    {
        $this->authorize('view', $financialTransaction);

        return response()->json([
            'data' => $financialTransaction->load(['category:id,name,type', 'activity:id,title', 'creator:id,name', 'attachments']),
        ]);
    }

    public function updateTransaction(TransactionRequest $request, FinancialTransaction $financialTransaction): JsonResponse
    {
        $this->authorize('update', $financialTransaction);

        try {
            $transaction = $this->financeService->updateTransaction(
                $financialTransaction,
                $request->safe()->all(),
                $request->user()
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Transaksi keuangan berhasil diperbarui.',
            'data' => $transaction,
        ]);
    }

    public function destroyTransaction(Request $request, FinancialTransaction $financialTransaction): JsonResponse
    {
        $this->authorize('delete', $financialTransaction);

        $this->financeService->deleteTransaction($financialTransaction, $request->user());

        return response()->json(['message' => 'Transaksi keuangan dihapus.']);
    }

    public function storeAttachment(AttachmentRequest $request, FinancialTransaction $financialTransaction): JsonResponse
    {
        $this->authorize('create', FinancialAttachment::class);

        try {
            $attachment = $this->financeService->storeAttachment(
                $financialTransaction,
                $request->file('attachment'),
                $request->user()
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Lampiran bukti transaksi berhasil diunggah.',
            'data' => $attachment,
        ], 201);
    }

    public function downloadAttachment(FinancialAttachment $financialAttachment): BinaryFileResponse
    {
        $this->authorize('view', $financialAttachment);

        $path = $this->financeService->attachmentDownloadPath($financialAttachment);

        return response()->download($path, PrivateFile::downloadName($financialAttachment->original_filename, 'lampiran'));
    }

    public function destroyAttachment(Request $request, FinancialAttachment $financialAttachment): JsonResponse
    {
        $this->authorize('delete', $financialAttachment);

        $this->financeService->deleteAttachment($financialAttachment, $request->user());

        return response()->json(['message' => 'Lampiran bukti transaksi dihapus.']);
    }

    public function summary(SummaryFilterRequest $request): JsonResponse
    {
        $this->authorize('viewAny', FinancialTransaction::class);

        $filters = $request->validated();

        return response()->json($this->financeService->summary([
            'date_from' => $filters['date_from'] ?? null,
            'date_to' => $filters['date_to'] ?? null,
            'category_id' => $filters['category_id'] ?? null,
            'activity_id' => $filters['activity_id'] ?? null,
        ]));
    }
}
