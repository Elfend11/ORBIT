<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\StoreActivityRequest;
use App\Http\Requests\Organization\UpdateActivityRequest;
use App\Models\Activity;
use App\Services\ActivityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ActivityController extends Controller
{
    public function __construct(private readonly ActivityService $activityService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Activity::class);

        $activities = $this->activityService->list($request->integer('per_page', 15));

        return response()->json($activities);
    }

    public function store(StoreActivityRequest $request): JsonResponse
    {
        $this->authorize('create', Activity::class);

        $activity = $this->activityService->create($request->validated(), $request->user());

        return response()->json(['data' => $activity], 201);
    }

    public function show(Activity $activity): JsonResponse
    {
        $this->authorize('view', $activity);

        return response()->json([
            'data' => $activity->load(['workProgram:id,title', 'schedules', 'responsibles:id,full_name']),
        ]);
    }

    public function update(UpdateActivityRequest $request, Activity $activity): JsonResponse
    {
        $this->authorize('update', $activity);

        $activity = $this->activityService->update($activity, $request->validated(), $request->user());

        return response()->json(['data' => $activity]);
    }

    public function destroy(Request $request, Activity $activity): JsonResponse
    {
        $this->authorize('delete', $activity);

        try {
            $this->activityService->delete($activity, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Kegiatan dihapus.']);
    }
}
