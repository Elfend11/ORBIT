<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\AuditLogFilterRequest;
use App\Models\AuditLog;
use App\Services\AuditLogQueryService;
use Illuminate\Http\JsonResponse;

class AuditLogController extends Controller
{
    public function __construct(private readonly AuditLogQueryService $auditLogQueryService)
    {
    }

    public function index(AuditLogFilterRequest $request): JsonResponse
    {
        $this->authorize('viewAny', AuditLog::class);

        return response()->json($this->auditLogQueryService->list($request->validated()));
    }

    public function show(int $auditLog): JsonResponse
    {
        $log = AuditLog::findOrFail($auditLog);
        $this->authorize('view', $log);

        return response()->json([
            'data' => $this->auditLogQueryService->find($log->id),
        ]);
    }
}
