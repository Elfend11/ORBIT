<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\WorkProgram;
use App\Services\AuditLogService;
use App\Services\ProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkProgramController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly ProgressService $progressService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', WorkProgram::class);

        $programs = WorkProgram::with('division:id,name')
            ->withCount('tasks')
            ->orderByDesc('period_year')
            ->paginate($request->integer('per_page', 15));

        return response()->json($programs);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', WorkProgram::class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'objective' => ['nullable', 'string'],
            'target' => ['nullable', 'string'],
            'division_id' => ['required', 'integer', 'exists:divisions,id'],
            'period_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['nullable', 'string', 'in:planned,ongoing,completed,cancelled'],
        ]);

        $program = DB::transaction(function () use ($validated, $request) {
            $program = WorkProgram::create([
                ...$validated,
                'created_by' => $request->user()->id,
            ]);

            $this->auditLogService->record($request->user(), 'create', 'work_programs', $program->id, null, $program->toArray());

            return $program;
        });

        return response()->json(['data' => $program], 201);
    }

    public function show(WorkProgram $workProgram): JsonResponse
    {
        $this->authorize('view', $workProgram);

        return response()->json([
            'data' => $workProgram->load(['division:id,name', 'tasks.members:id,full_name', 'progressAdjustments']),
        ]);
    }

    public function update(Request $request, WorkProgram $workProgram): JsonResponse
    {
        $this->authorize('update', $workProgram);

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'objective' => ['nullable', 'string'],
            'target' => ['nullable', 'string'],
            'division_id' => ['sometimes', 'integer', 'exists:divisions,id'],
            'period_year' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['sometimes', 'string', 'in:planned,ongoing,completed,cancelled'],
        ]);

        $workProgram = DB::transaction(function () use ($validated, $workProgram, $request) {
            $old = $workProgram->toArray();
            $workProgram->update($validated);
            $this->auditLogService->record($request->user(), 'update', 'work_programs', $workProgram->id, $old, $workProgram->fresh()->toArray());

            return $workProgram->fresh();
        });

        return response()->json(['data' => $workProgram]);
    }

    public function destroy(Request $request, WorkProgram $workProgram): JsonResponse
    {
        $this->authorize('delete', $workProgram);

        if ($workProgram->tasks()->exists() || $workProgram->progressAdjustments()->exists()
            || $workProgram->activities()->exists() || $workProgram->evaluations()->exists()) {
            return response()->json([
                'message' => 'Program kerja tidak dapat dihapus karena masih memiliki tugas, penyesuaian progres, kegiatan, atau evaluasi.',
            ], 422);
        }

        DB::transaction(function () use ($request, $workProgram) {
            $old = $workProgram->toArray();
            $workProgram->delete();
            $this->auditLogService->record($request->user(), 'delete', 'work_programs', $old['id'], $old, null);
        });

        return response()->json(['message' => 'Program kerja dihapus.']);
    }

    public function adjustProgress(Request $request, WorkProgram $workProgram): JsonResponse
    {
        $this->authorize('update', $workProgram);

        $validated = $request->validate([
            'adjusted_progress_value' => ['required', 'numeric', 'min:0', 'max:100'],
            'reason' => ['required', 'string', 'min:5'],
        ]);

        $adjustment = $this->progressService->adjustManually(
            $workProgram,
            (float) $validated['adjusted_progress_value'],
            $validated['reason'],
            $request->user()
        );

        return response()->json([
            'data' => $adjustment,
            'work_program' => $workProgram->fresh(),
        ]);
    }
}
