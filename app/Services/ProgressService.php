<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\ProgressAdjustment;
use App\Models\WorkProgram;
use Illuminate\Support\Facades\DB;

class ProgressService
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function recalculate(WorkProgram $workProgram): WorkProgram
    {
        return DB::transaction(function () use ($workProgram) {
            $locked = WorkProgram::query()->whereKey($workProgram->id)->lockForUpdate()->firstOrFail();
            $total = $locked->tasks()->count();
            $completed = $locked->tasks()->where('status', 'Selesai')->count();
            $autoProgress = $total > 0 ? round(($completed / $total) * 100, 2) : 0.0;
            $hasManualAdjustment = $locked->progressAdjustments()->exists();

            $locked->auto_progress = $autoProgress;
            if (! $hasManualAdjustment) {
                $locked->final_progress = $autoProgress;
            }
            $locked->save();

            return $locked;
        }, 3);
    }

    public function adjustManually(
        WorkProgram $workProgram,
        float $adjustedValue,
        string $reason,
        Admin $admin
    ): ProgressAdjustment {
        return DB::transaction(function () use ($workProgram, $adjustedValue, $reason, $admin) {
            $locked = WorkProgram::query()->whereKey($workProgram->id)->lockForUpdate()->firstOrFail();
            $oldFinal = $locked->final_progress;

            $adjustment = ProgressAdjustment::create([
                'work_program_id' => $locked->id,
                'auto_progress_value' => $locked->auto_progress,
                'adjusted_progress_value' => $adjustedValue,
                'reason' => $reason,
                'adjusted_by' => $admin->id,
            ]);

            $locked->final_progress = $adjustedValue;
            $locked->save();

            $this->auditLogService->record(
                $admin,
                'adjust_progress',
                'work_programs',
                $workProgram->id,
                ['final_progress' => $oldFinal],
                ['final_progress' => $adjustedValue, 'reason' => $reason]
            );

            return $adjustment;
        }, 3);
    }
}
