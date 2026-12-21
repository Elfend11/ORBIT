<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\StoreDivisionRequest;
use App\Http\Requests\Organization\UpdateDivisionRequest;
use App\Models\Division;
use App\Services\DivisionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class DivisionController extends Controller
{
    public function __construct(private readonly DivisionService $divisionService)
    {
    }

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Division::class);

        return response()->json(['data' => $this->divisionService->list()]);
    }

    public function store(StoreDivisionRequest $request): JsonResponse
    {
        $this->authorize('create', Division::class);

        $division = $this->divisionService->create($request->validated(), $request->user());

        return response()->json(['data' => $division], 201);
    }

    public function update(UpdateDivisionRequest $request, Division $division): JsonResponse
    {
        $this->authorize('update', $division);

        $division = $this->divisionService->update($division, $request->validated(), $request->user());

        return response()->json(['data' => $division]);
    }

    public function destroy(Request $request, Division $division): JsonResponse
    {
        $this->authorize('delete', $division);

        try {
            $this->divisionService->delete($division, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Divisi dihapus.']);
    }
}
