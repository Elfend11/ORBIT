<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Position;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PositionController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Position::class);

        return response()->json(['data' => Position::orderBy('level')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Position::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:positions,name'],
            'level' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string'],
        ]);

        $position = DB::transaction(function () use ($validated, $request) {
            $position = Position::create($validated);
            $this->auditLogService->record($request->user(), 'create', 'positions', $position->id, null, $position->toArray());

            return $position;
        });

        return response()->json(['data' => $position], 201);
    }

    public function update(Request $request, Position $position): JsonResponse
    {
        $this->authorize('update', $position);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:positions,name,'.$position->id],
            'level' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string'],
        ]);

        $position = DB::transaction(function () use ($validated, $position, $request) {
            $old = $position->toArray();
            $position->update($validated);
            $this->auditLogService->record($request->user(), 'update', 'positions', $position->id, $old, $position->fresh()->toArray());

            return $position->fresh();
        });

        return response()->json(['data' => $position]);
    }

    public function destroy(Request $request, Position $position): JsonResponse
    {
        $this->authorize('delete', $position);

        if ($position->members()->exists()) {
            return response()->json(['message' => 'Jabatan tidak dapat dihapus karena masih digunakan anggota.'], 422);
        }

        DB::transaction(function () use ($request, $position) {
            $old = $position->toArray();
            $position->delete();
            $this->auditLogService->record($request->user(), 'delete', 'positions', $old['id'], $old, null);
        });

        return response()->json(['message' => 'Jabatan dihapus.']);
    }
}
