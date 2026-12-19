<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActivityController extends Controller
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Activity::class);

        $activities = Activity::with(['workProgram:id,title', 'schedules', 'responsibles:id,full_name'])
            ->latest('id')
            ->paginate($request->integer('per_page', 15));

        return response()->json($activities);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Activity::class);

        $validated = $request->validate([
            'work_program_id' => ['nullable', 'integer', 'exists:work_programs,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'in:planned,ongoing,completed,cancelled'],
            'is_public' => ['nullable', 'boolean'],
            'schedules' => ['nullable', 'array'],
            'schedules.*.start_datetime' => ['required', 'date'],
            'schedules.*.end_datetime' => ['nullable', 'date', 'after_or_equal:schedules.*.start_datetime'],
            'schedules.*.location' => ['nullable', 'string', 'max:255'],
            'schedules.*.notes' => ['nullable', 'string'],
            'responsible_ids' => ['nullable', 'array'],
            'responsible_ids.*' => ['integer', 'exists:members,id'],
        ]);

        $activity = DB::transaction(function () use ($validated, $request) {
            $activity = Activity::create(collect($validated)->except(['schedules', 'responsible_ids'])->toArray());

            if (! empty($validated['schedules'])) {
                foreach ($validated['schedules'] as $schedule) {
                    $activity->schedules()->create($schedule);
                }
            }

            if (! empty($validated['responsible_ids'])) {
                $activity->responsibles()->sync($validated['responsible_ids']);
            }

            $this->auditLogService->record($request->user(), 'create', 'activities', $activity->id, null, $activity->toArray());

            return $activity->load(['schedules', 'responsibles:id,full_name']);
        });

        return response()->json(['data' => $activity], 201);
    }

    public function show(Activity $activity): JsonResponse
    {
        $this->authorize('view', $activity);

        return response()->json([
            'data' => $activity->load(['workProgram:id,title', 'schedules', 'responsibles:id,full_name']),
        ]);
    }

    public function update(Request $request, Activity $activity): JsonResponse
    {
        $this->authorize('update', $activity);

        $validated = $request->validate([
            'work_program_id' => ['nullable', 'integer', 'exists:work_programs,id'],
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'string', 'in:planned,ongoing,completed,cancelled'],
            'is_public' => ['sometimes', 'boolean'],
            'schedules' => ['nullable', 'array'],
            'schedules.*.start_datetime' => ['required', 'date'],
            'schedules.*.end_datetime' => ['nullable', 'date', 'after_or_equal:schedules.*.start_datetime'],
            'schedules.*.location' => ['nullable', 'string', 'max:255'],
            'schedules.*.notes' => ['nullable', 'string'],
            'responsible_ids' => ['nullable', 'array'],
            'responsible_ids.*' => ['integer', 'exists:members,id'],
        ]);

        $activity = DB::transaction(function () use ($validated, $activity, $request) {
            $old = $activity->toArray();
            $activity->update(collect($validated)->except(['schedules', 'responsible_ids'])->toArray());

            if (array_key_exists('schedules', $validated)) {
                $activity->schedules()->delete();
                foreach ($validated['schedules'] ?? [] as $schedule) {
                    $activity->schedules()->create($schedule);
                }
            }

            if (array_key_exists('responsible_ids', $validated)) {
                $activity->responsibles()->sync($validated['responsible_ids'] ?? []);
            }

            $this->auditLogService->record($request->user(), 'update', 'activities', $activity->id, $old, $activity->toArray());

            return $activity->load(['schedules', 'responsibles:id,full_name']);
        });

        return response()->json(['data' => $activity]);
    }

    public function destroy(Request $request, Activity $activity): JsonResponse
    {
        $this->authorize('delete', $activity);

        if ($activity->lpjDocuments()->exists() || $activity->financialTransactions()->exists()
            || $activity->evaluations()->exists()) {
            return response()->json([
                'message' => 'Kegiatan tidak dapat dihapus karena memiliki dokumen LPJ, transaksi keuangan, atau evaluasi.',
            ], 422);
        }

        DB::transaction(function () use ($request, $activity) {
            $old = $activity->toArray();
            $activity->delete();
            $this->auditLogService->record($request->user(), 'delete', 'activities', $old['id'], $old, null);
        });

        return response()->json(['message' => 'Kegiatan dihapus.']);
    }
}
