<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\WorkProgram;
use App\Services\AuditLogService;
use App\Services\ProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TaskController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly ProgressService $progressService
    ) {
    }

    public function store(Request $request, WorkProgram $workProgram): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'status' => ['nullable', 'in:Belum Dikerjakan,Sedang Dikerjakan,Menunggu Verifikasi,Selesai'],
            'due_date' => ['nullable', 'date'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', 'exists:members,id'],
        ]);

        $task = DB::transaction(function () use ($validated, $workProgram, $request) {
            $task = $workProgram->tasks()->create([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'status' => $validated['status'] ?? 'Belum Dikerjakan',
                'due_date' => $validated['due_date'] ?? null,
                'verified_at' => ($validated['status'] ?? null) === 'Selesai' ? now() : null,
                'verified_by' => ($validated['status'] ?? null) === 'Selesai' ? $request->user()->id : null,
            ]);

            if (! empty($validated['member_ids'])) {
                $task->members()->sync($validated['member_ids']);
            }

            $this->progressService->recalculate($workProgram);
            $this->auditLogService->record($request->user(), 'create', 'tasks', $task->id, null, $task->toArray());

            return $task->load('members:id,full_name');
        });

        return response()->json(['data' => $task], 201);
    }

    public function update(Request $request, Task $task): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'in:Belum Dikerjakan,Sedang Dikerjakan,Menunggu Verifikasi,Selesai'],
            'due_date' => ['nullable', 'date'],
            'member_ids' => ['nullable', 'array'],
            'member_ids.*' => ['integer', 'exists:members,id'],
        ]);

        $task = DB::transaction(function () use ($validated, $task, $request) {
            $old = $task->toArray();

            $payload = collect($validated)->except('member_ids')->toArray();
            if (($validated['status'] ?? null) === 'Selesai') {
                $payload['verified_at'] = now();
                $payload['verified_by'] = $request->user()->id;
            } elseif (array_key_exists('status', $validated)) {
                $payload['verified_at'] = null;
                $payload['verified_by'] = null;
            }

            $task->update($payload);

            if (array_key_exists('member_ids', $validated)) {
                $task->members()->sync($validated['member_ids'] ?? []);
            }

            $this->progressService->recalculate($task->workProgram);
            $this->auditLogService->record($request->user(), 'update', 'tasks', $task->id, $old, $task->toArray());

            return $task->load('members:id,full_name');
        });

        return response()->json(['data' => $task]);
    }

    public function destroy(Request $request, Task $task): JsonResponse
    {
        DB::transaction(function () use ($task, $request) {
            $old = $task->toArray();
            $workProgram = $task->workProgram;
            $task->delete();
            $this->progressService->recalculate($workProgram);
            $this->auditLogService->record($request->user(), 'delete', 'tasks', $old['id'], $old, null);
        });

        return response()->json(['message' => 'Tugas dihapus.']);
    }
}
