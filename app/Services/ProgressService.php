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
        $total = $workProgram->tasks()->count();
        $completed = $workProgram->tasks()->where('status', 'Selesai')->count();

        $autoProgress = $total > 0 ? round(($completed / $total) * 100, 2) : 0.0;

        $hasManualAdjustment = $workProgram->progressAdjustments()->exists();

        $workProgram->auto_progress = $autoProgress;
        if (! $hasManualAdjustment) {
            $workProgram->final_progress = $autoProgress;
        }
        $workProgram->save();

        return $workProgram;
    }

    public function adjustManually(
        WorkProgram $workProgram,
        float $adjustedValue,
        string $reason,
        Admin $admin
    ): ProgressAdjustment {
        return DB::transaction(function () use ($workProgram, $adjustedValue, $reason, $admin) {
            $oldFinal = $workProgram->final_progress;

            $adjustment = ProgressAdjustment::create([
                'work_program_id' => $workProgram->id,
                'auto_progress_value' => $workProgram->auto_progress,
                'adjusted_progress_value' => $adjustedValue,
                'reason' => $reason,
                'adjusted_by' => $admin->id,
            ]);

            $workProgram->final_progress = $adjustedValue;
            $workProgram->save();

            $this->auditLogService->record(
                $admin,
                'adjust_progress',
                'work_programs',
                $workProgram->id,
                ['final_progress' => $oldFinal],
                ['final_progress' => $adjustedValue, 'reason' => $reason]
            );

            return $adjustment;
        });
    }
}
