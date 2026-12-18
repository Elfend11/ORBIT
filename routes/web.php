<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Internal\ActivityController;
use App\Http\Controllers\Internal\AuditLogController;
use App\Http\Controllers\Internal\DashboardController;
use App\Http\Controllers\Internal\DivisionController;
use App\Http\Controllers\Internal\EvaluationController;
use App\Http\Controllers\Internal\FinanceController;
use App\Http\Controllers\Internal\LpjDocumentController;
use App\Http\Controllers\Internal\ReportController;
use App\Http\Controllers\Internal\MemberController;
use App\Http\Controllers\Internal\PositionController;
use App\Http\Controllers\Internal\PublicContentController;
use App\Http\Controllers\Internal\TaskController;
use App\Http\Controllers\Internal\WorkProgramController;
use App\Http\Controllers\Public\PublicWebsiteController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json(['app' => 'ORBIT', 'status' => 'ok']);
});

Route::prefix('public')->group(function () {
    Route::get('/organization', [PublicWebsiteController::class, 'organization'])->name('public.organization');
    Route::get('/members', [PublicWebsiteController::class, 'members'])->name('public.members');
    Route::get('/members/statistics', [PublicWebsiteController::class, 'memberStatistics'])->name('public.members.statistics');
    Route::get('/activities', [PublicWebsiteController::class, 'activities'])->name('public.activities');
    Route::get('/contents', [PublicWebsiteController::class, 'contents'])->name('public.contents');
    Route::get('/contents/{slug}', [PublicWebsiteController::class, 'showContent'])->name('public.contents.show');
});

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->name('login');
    Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware('auth')
        ->name('logout');
});

Route::prefix('internal')
    ->middleware(['auth', 'role:ketua,sekretaris'])
    ->group(function () {
        Route::get('/me', [AuthController::class, 'me'])->name('internal.me');
        Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->name('internal.dashboard.summary');

        Route::get('/operational-check', function () {
            return response()->json(['access' => 'read-granted']);
        })->name('internal.operational.read');

        Route::post('/operational-check', function () {
            return response()->json(['access' => 'write-granted'], 201);
        })->middleware('role:sekretaris')->name('internal.operational.write');

        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('internal.audit-logs.index');
        Route::get('/audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('internal.audit-logs.show');

        // Read-only endpoints (Ketua & Sekretaris)
        Route::get('/divisions', [DivisionController::class, 'index']);
        Route::get('/positions', [PositionController::class, 'index']);
        Route::get('/members', [MemberController::class, 'index']);
        Route::get('/members/{member}', [MemberController::class, 'show']);
        Route::get('/work-programs', [WorkProgramController::class, 'index']);
        Route::get('/work-programs/{workProgram}', [WorkProgramController::class, 'show']);
        Route::get('/activities', [ActivityController::class, 'index']);
        Route::get('/activities/{activity}', [ActivityController::class, 'show']);
        Route::get('/lpj-documents', [LpjDocumentController::class, 'index']);
        Route::get('/lpj-documents/{lpjDocument}', [LpjDocumentController::class, 'show']);
        Route::get('/lpj-documents/{lpjDocument}/download', [LpjDocumentController::class, 'download']);

        Route::get('/finance/categories', [FinanceController::class, 'categories']);
        Route::get('/finance/transactions', [FinanceController::class, 'transactions']);
        Route::get('/finance/transactions/{financialTransaction}', [FinanceController::class, 'showTransaction']);
        Route::get('/finance/attachments/{financialAttachment}/download', [FinanceController::class, 'downloadAttachment']);
        Route::get('/finance/summary', [FinanceController::class, 'summary']);

        Route::get('/evaluations', [EvaluationController::class, 'index']);
        Route::get('/evaluations/{evaluation}', [EvaluationController::class, 'show']);
        Route::get('/public-contents', [PublicContentController::class, 'index']);
        Route::get('/public-contents/{publicContent}', [PublicContentController::class, 'show']);
        Route::get('/reports', [ReportController::class, 'index']);
        Route::get('/reports/{report}', [ReportController::class, 'show']);
        Route::get('/reports/{report}/download', [ReportController::class, 'download']);

        // Write endpoints (Sekretaris only)
        Route::middleware('role:sekretaris')->group(function () {
            Route::post('/divisions', [DivisionController::class, 'store']);
            Route::put('/divisions/{division}', [DivisionController::class, 'update']);
            Route::delete('/divisions/{division}', [DivisionController::class, 'destroy']);

            Route::post('/positions', [PositionController::class, 'store']);
            Route::put('/positions/{position}', [PositionController::class, 'update']);
            Route::delete('/positions/{position}', [PositionController::class, 'destroy']);

            Route::post('/members', [MemberController::class, 'store']);
            Route::put('/members/{member}', [MemberController::class, 'update']);
            Route::delete('/members/{member}', [MemberController::class, 'destroy']);

            Route::post('/work-programs', [WorkProgramController::class, 'store']);
            Route::put('/work-programs/{workProgram}', [WorkProgramController::class, 'update']);
            Route::delete('/work-programs/{workProgram}', [WorkProgramController::class, 'destroy']);
            Route::post('/work-programs/{workProgram}/adjust-progress', [WorkProgramController::class, 'adjustProgress']);

            Route::post('/work-programs/{workProgram}/tasks', [TaskController::class, 'store']);
            Route::put('/tasks/{task}', [TaskController::class, 'update']);
            Route::delete('/tasks/{task}', [TaskController::class, 'destroy']);

            Route::post('/activities', [ActivityController::class, 'store']);
            Route::put('/activities/{activity}', [ActivityController::class, 'update']);
            Route::delete('/activities/{activity}', [ActivityController::class, 'destroy']);

            Route::post('/lpj-documents', [LpjDocumentController::class, 'store']);
            Route::post('/lpj-documents/{lpjDocument}/extract', [LpjDocumentController::class, 'extract']);
            Route::put('/lpj-documents/{lpjDocument}/extraction', [LpjDocumentController::class, 'updateExtraction']);
            Route::post('/lpj-documents/{lpjDocument}/verify', [LpjDocumentController::class, 'verify']);

            Route::post('/finance/categories', [FinanceController::class, 'storeCategory']);
            Route::put('/finance/categories/{financialCategory}', [FinanceController::class, 'updateCategory']);
            Route::delete('/finance/categories/{financialCategory}', [FinanceController::class, 'destroyCategory']);

            Route::post('/finance/transactions', [FinanceController::class, 'storeTransaction']);
            Route::put('/finance/transactions/{financialTransaction}', [FinanceController::class, 'updateTransaction']);
            Route::delete('/finance/transactions/{financialTransaction}', [FinanceController::class, 'destroyTransaction']);

            Route::post('/finance/transactions/{financialTransaction}/attachments', [FinanceController::class, 'storeAttachment']);
            Route::delete('/finance/attachments/{financialAttachment}', [FinanceController::class, 'destroyAttachment']);

            Route::post('/evaluations', [EvaluationController::class, 'store']);
            Route::put('/evaluations/{evaluation}', [EvaluationController::class, 'update']);
            Route::delete('/evaluations/{evaluation}', [EvaluationController::class, 'destroy']);

            Route::post('/public-contents', [PublicContentController::class, 'store']);
            Route::put('/public-contents/{publicContent}', [PublicContentController::class, 'update']);
            Route::delete('/public-contents/{publicContent}', [PublicContentController::class, 'destroy']);

            Route::post('/reports/generate', [ReportController::class, 'generate']);
            Route::put('/reports/{report}', [ReportController::class, 'update']);
            Route::delete('/reports/{report}', [ReportController::class, 'destroy']);
        });
    });
