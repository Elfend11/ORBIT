<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\StorePositionRequest;
use App\Http\Requests\Organization\UpdatePositionRequest;
use App\Models\Position;
use App\Services\PositionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PositionController extends Controller
{
    public function __construct(private readonly PositionService $positionService)
    {
    }

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Position::class);

        return response()->json(['data' => $this->positionService->list()]);
    }

    public function store(StorePositionRequest $request): JsonResponse
    {
        $this->authorize('create', Position::class);

        $position = $this->positionService->create($request->validated(), $request->user());

        return response()->json(['data' => $position], 201);
    }

    public function update(UpdatePositionRequest $request, Position $position): JsonResponse
    {
        $this->authorize('update', $position);

        $position = $this->positionService->update($position, $request->validated(), $request->user());

        return response()->json(['data' => $position]);
    }

    public function destroy(Request $request, Position $position): JsonResponse
    {
        $this->authorize('delete', $position);

        try {
            $this->positionService->delete($position, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Jabatan dihapus.']);
    }
}
