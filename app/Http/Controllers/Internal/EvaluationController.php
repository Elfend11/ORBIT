<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Evaluation\EvaluationRequest;
use App\Models\Evaluation;
use App\Services\EvaluationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class EvaluationController extends Controller
{
    public function __construct(private readonly EvaluationService $evaluationService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Evaluation::class);

        $filters = $request->validate([
            'work_program_id' => ['nullable', 'integer', 'exists:work_programs,id'],
            'activity_id' => ['nullable', 'integer', 'exists:activities,id'],
            'date_from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:date_to'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json($this->evaluationService->list([
            'work_program_id' => $filters['work_program_id'] ?? null,
            'activity_id' => $filters['activity_id'] ?? null,
            'date_from' => $filters['date_from'] ?? null,
            'date_to' => $filters['date_to'] ?? null,
            'search' => $filters['search'] ?? null,
            'per_page' => $filters['per_page'] ?? 15,
        ]));
    }

    public function store(EvaluationRequest $request): JsonResponse
    {
        $this->authorize('create', Evaluation::class);

        try {
            $evaluation = $this->evaluationService->create($request->safe()->all(), $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Evaluasi berhasil dicatat.',
            'data' => $evaluation,
        ], 201);
    }

    public function show(Evaluation $evaluation): JsonResponse
    {
        $this->authorize('view', $evaluation);

        return response()->json([
            'data' => $this->evaluationService->loadRelations($evaluation),
        ]);
    }

    public function update(EvaluationRequest $request, Evaluation $evaluation): JsonResponse
    {
        $this->authorize('update', $evaluation);

        try {
            $evaluation = $this->evaluationService->update($evaluation, $request->safe()->all(), $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Evaluasi berhasil diperbarui.',
            'data' => $evaluation,
        ]);
    }

    public function destroy(Request $request, Evaluation $evaluation): JsonResponse
    {
        $this->authorize('delete', $evaluation);

        $this->evaluationService->delete($evaluation, $request->user());

        return response()->json(['message' => 'Evaluasi dihapus.']);
    }
}
