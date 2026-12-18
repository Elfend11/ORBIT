<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\AuditLogFilterRequest;
use App\Services\AuditLogQueryService;
use Illuminate\Http\JsonResponse;

class AuditLogController extends Controller
{
    public function __construct(private readonly AuditLogQueryService $auditLogQueryService)
    {
    }

    public function index(AuditLogFilterRequest $request): JsonResponse
    {
        return response()->json($this->auditLogQueryService->list($request->validated()));
    }

    public function show(int $auditLog): JsonResponse
    {
        return response()->json([
            'data' => $this->auditLogQueryService->find($auditLog),
        ]);
    }
}
