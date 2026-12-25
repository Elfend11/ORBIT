<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Task;
use App\Models\WorkProgram;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TaskService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly ProgressService $progressService
    ) {
    }

    public function create(WorkProgram $workProgram, array $data, Admin $admin): Task
    {
        $status = $data['status'] ?? 'Belum Dikerjakan';
        $this->assertStatusIsNotFinal($status);

        return DB::transaction(function () use ($workProgram, $data, $status, $admin) {
            $task = $workProgram->tasks()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'status' => $status,
                'due_date' => $data['due_date'] ?? null,
                'verified_at' => null,
                'verified_by' => null,
            ]);

            if (array_key_exists('member_ids', $data)) {
                $task->members()->sync($data['member_ids'] ?? []);
            }

            $this->progressService->recalculate($workProgram);
            $this->auditLogService->record($admin, 'create', 'tasks', $task->id, null, $task->toArray());

            return $task->load('members:id,full_name');
        });
    }

    public function update(Task $task, array $data, Admin $admin): Task
    {
        if (array_key_exists('status', $data)) {
            $this->assertStatusIsNotFinal($data['status']);
        }

        return DB::transaction(function () use ($task, $data, $admin) {
            $old = $task->toArray();
            $payload = collect($data)->except('member_ids')->toArray();

            if (array_key_exists('status', $payload)) {
                $payload['verified_at'] = null;
                $payload['verified_by'] = null;
            }

            $task->update($payload);

            if (array_key_exists('member_ids', $data)) {
                $task->members()->sync($data['member_ids'] ?? []);
            }

            $this->progressService->recalculate($task->workProgram);
            $this->auditLogService->record($admin, 'update', 'tasks', $task->id, $old, $task->fresh()->toArray());

            return $task->fresh()->load('members:id,full_name');
        });
    }

    public function verify(Task $task, Admin $admin): Task
    {
        return DB::transaction(function () use ($task, $admin) {
            $fresh = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status !== 'Menunggu Verifikasi') {
                throw new RuntimeException('Tugas hanya dapat diverifikasi dari status Menunggu Verifikasi.');
            }

            $old = $fresh->toArray();
            $fresh->update([
                'status' => 'Selesai',
                'verified_at' => now(),
                'verified_by' => $admin->id,
            ]);

            $this->progressService->recalculate($fresh->workProgram);
            $this->auditLogService->record($admin, 'verify', 'tasks', $fresh->id, $old, $fresh->fresh()->toArray());

            return $fresh->fresh()->load(['members:id,full_name', 'verifier:id,name']);
        }, 3);
    }

    public function reject(Task $task, string $reason, Admin $admin): Task
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('Alasan penolakan wajib diisi.');
        }

        return DB::transaction(function () use ($task, $reason, $admin) {
            $fresh = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status !== 'Menunggu Verifikasi') {
                throw new RuntimeException('Tugas hanya dapat ditolak dari status Menunggu Verifikasi.');
            }

            $old = $fresh->toArray();
            $fresh->update([
                'status' => 'Sedang Dikerjakan',
                'verified_at' => null,
                'verified_by' => null,
            ]);

            $this->progressService->recalculate($fresh->workProgram);

            $new = $fresh->fresh()->toArray();
            $new['rejection_reason'] = $reason;
            $this->auditLogService->record($admin, 'reject', 'tasks', $fresh->id, $old, $new);

            return $fresh->fresh()->load(['members:id,full_name', 'verifier:id,name']);
        }, 3);
    }

    public function delete(Task $task, Admin $admin): void
    {
        DB::transaction(function () use ($task, $admin) {
            $old = $task->toArray();
            $workProgram = $task->workProgram;
            $task->delete();
            $this->progressService->recalculate($workProgram);
            $this->auditLogService->record($admin, 'delete', 'tasks', $old['id'], $old, null);
        });
    }

    private function assertStatusIsNotFinal(string $status): void
    {
        if ($status === 'Selesai') {
            throw new RuntimeException('Status Selesai hanya dapat ditetapkan melalui verifikasi Sekretaris.');
        }
    }
}
