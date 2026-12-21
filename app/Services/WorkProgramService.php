<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\WorkProgram;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WorkProgramService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly ProgressService $progressService
    ) {
    }

    public function list(int $perPage = 15): LengthAwarePaginator
    {
        return WorkProgram::with('division:id,name')
            ->withCount('tasks')
            ->orderByDesc('period_year')
            ->paginate($perPage);
    }

    public function create(array $data, Admin $admin): WorkProgram
    {
        return DB::transaction(function () use ($data, $admin) {
            $program = WorkProgram::create([
                ...$data,
                'created_by' => $admin->id,
            ]);

            $this->auditLogService->record($admin, 'create', 'work_programs', $program->id, null, $program->toArray());

            return $program;
        });
    }

    public function update(WorkProgram $workProgram, array $data, Admin $admin): WorkProgram
    {
        return DB::transaction(function () use ($workProgram, $data, $admin) {
            $old = $workProgram->toArray();
            $workProgram->update($data);
            $this->auditLogService->record($admin, 'update', 'work_programs', $workProgram->id, $old, $workProgram->fresh()->toArray());

            return $workProgram->fresh();
        });
    }

    public function delete(WorkProgram $workProgram, Admin $admin): void
    {
        if ($workProgram->tasks()->exists() || $workProgram->progressAdjustments()->exists()
            || $workProgram->activities()->exists() || $workProgram->evaluations()->exists()) {
            throw new RuntimeException('Program kerja tidak dapat dihapus karena masih memiliki tugas, penyesuaian progres, kegiatan, atau evaluasi.');
        }

        DB::transaction(function () use ($workProgram, $admin) {
            $old = $workProgram->toArray();
            $workProgram->delete();
            $this->auditLogService->record($admin, 'delete', 'work_programs', $old['id'], $old, null);
        });
    }

    public function adjustProgress(WorkProgram $workProgram, float $adjustedProgress, string $reason, Admin $admin)
    {
        return $this->progressService->adjustManually($workProgram, $adjustedProgress, $reason, $admin);
    }
}
