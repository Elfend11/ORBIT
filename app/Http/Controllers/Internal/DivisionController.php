<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DivisionController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Division::class);

        return response()->json(['data' => Division::orderBy('name')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Division::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:divisions,name'],
            'description' => ['nullable', 'string'],
        ]);

        $division = DB::transaction(function () use ($validated, $request) {
            $division = Division::create($validated);
            $this->auditLogService->record($request->user(), 'create', 'divisions', $division->id, null, $division->toArray());

            return $division;
        });

        return response()->json(['data' => $division], 201);
    }

    public function update(Request $request, Division $division): JsonResponse
    {
        $this->authorize('update', $division);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:divisions,name,'.$division->id],
            'description' => ['nullable', 'string'],
        ]);

        $division = DB::transaction(function () use ($validated, $division, $request) {
            $old = $division->toArray();
            $division->update($validated);
            $this->auditLogService->record($request->user(), 'update', 'divisions', $division->id, $old, $division->fresh()->toArray());

            return $division->fresh();
        });

        return response()->json(['data' => $division]);
    }

    public function destroy(Request $request, Division $division): JsonResponse
    {
        $this->authorize('delete', $division);

        if ($division->members()->exists()) {
            return response()->json(['message' => 'Divisi tidak dapat dihapus karena masih memiliki anggota.'], 422);
        }

        if ($division->workPrograms()->exists()) {
            return response()->json(['message' => 'Divisi tidak dapat dihapus karena masih digunakan oleh program kerja.'], 422);
        }

        DB::transaction(function () use ($request, $division) {
            $old = $division->toArray();
            $division->delete();
            $this->auditLogService->record($request->user(), 'delete', 'divisions', $old['id'], $old, null);
        });

        return response()->json(['message' => 'Divisi dihapus.']);
    }
}
