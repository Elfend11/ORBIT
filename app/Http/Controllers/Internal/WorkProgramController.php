<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\AdjustProgressRequest;
use App\Http\Requests\Organization\StoreWorkProgramRequest;
use App\Http\Requests\Organization\UpdateWorkProgramRequest;
use App\Models\WorkProgram;
use App\Services\WorkProgramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class WorkProgramController extends Controller
{
    public function __construct(private readonly WorkProgramService $workProgramService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', WorkProgram::class);

        $programs = $this->workProgramService->list($request->integer('per_page', 15));

        return response()->json($programs);
    }

    public function store(StoreWorkProgramRequest $request): JsonResponse
    {
        $this->authorize('create', WorkProgram::class);

        $program = $this->workProgramService->create($request->validated(), $request->user());

        return response()->json(['data' => $program], 201);
    }

    public function show(WorkProgram $workProgram): JsonResponse
    {
        $this->authorize('view', $workProgram);

        return response()->json([
            'data' => $workProgram->load(['division:id,name', 'tasks.members:id,full_name', 'progressAdjustments']),
        ]);
    }

    public function update(UpdateWorkProgramRequest $request, WorkProgram $workProgram): JsonResponse
    {
        $this->authorize('update', $workProgram);

        $workProgram = $this->workProgramService->update($workProgram, $request->validated(), $request->user());

        return response()->json(['data' => $workProgram]);
    }

    public function destroy(Request $request, WorkProgram $workProgram): JsonResponse
    {
        $this->authorize('delete', $workProgram);

        try {
            $this->workProgramService->delete($workProgram, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Program kerja dihapus.']);
    }

    public function adjustProgress(AdjustProgressRequest $request, WorkProgram $workProgram): JsonResponse
    {
        $this->authorize('update', $workProgram);

        $validated = $request->validated();

        $adjustment = $this->workProgramService->adjustProgress(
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
