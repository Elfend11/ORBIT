<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\RejectTaskRequest;
use App\Http\Requests\Internal\StoreTaskRequest;
use App\Http\Requests\Internal\UpdateTaskRequest;
use App\Models\Task;
use App\Models\WorkProgram;
use App\Services\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class TaskController extends Controller
{
    public function __construct(private readonly TaskService $taskService)
    {
    }

    public function store(StoreTaskRequest $request, WorkProgram $workProgram): JsonResponse
    {
        $this->authorize('create', Task::class);

        try {
            $task = $this->taskService->create($workProgram, $request->validated(), $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $task], 201);
    }

    public function update(UpdateTaskRequest $request, Task $task): JsonResponse
    {
        $this->authorize('update', $task);

        try {
            $task = $this->taskService->update($task, $request->validated(), $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $task]);
    }

    public function verify(Request $request, Task $task): JsonResponse
    {
        $this->authorize('update', $task);

        try {
            $task = $this->taskService->verify($task, $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Tugas berhasil diverifikasi dan ditandai Selesai.',
            'data' => $task,
        ]);
    }

    public function reject(RejectTaskRequest $request, Task $task): JsonResponse
    {
        $this->authorize('update', $task);

        try {
            $task = $this->taskService->reject($task, $request->validated('reason'), $request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Tugas berhasil ditolak dan dikembalikan ke status Sedang Dikerjakan.',
            'data' => $task,
        ]);
    }

    public function destroy(Request $request, Task $task): JsonResponse
    {
        $this->authorize('delete', $task);

        $this->taskService->delete($task, $request->user());

        return response()->json(['message' => 'Tugas dihapus.']);
    }
}
