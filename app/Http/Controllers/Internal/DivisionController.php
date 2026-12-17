<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DivisionController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => Division::orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:divisions,name'],
            'description' => ['nullable', 'string'],
        ]);

        $division = Division::create($validated);
        $this->auditLogService->record($request->user(), 'create', 'divisions', $division->id, null, $division->toArray());

        return response()->json(['data' => $division], 201);
    }

    public function update(Request $request, Division $division): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:divisions,name,'.$division->id],
            'description' => ['nullable', 'string'],
        ]);

        $old = $division->toArray();
        $division->update($validated);
        $this->auditLogService->record($request->user(), 'update', 'divisions', $division->id, $old, $division->toArray());

        return response()->json(['data' => $division]);
    }

    public function destroy(Request $request, Division $division): JsonResponse
    {
        if ($division->members()->exists()) {
            return response()->json(['message' => 'Divisi tidak dapat dihapus karena masih memiliki anggota.'], 422);
        }

        $old = $division->toArray();
        $division->delete();
        $this->auditLogService->record($request->user(), 'delete', 'divisions', $old['id'], $old, null);

        return response()->json(['message' => 'Divisi dihapus.']);
    }
}
