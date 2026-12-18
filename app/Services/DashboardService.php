<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\AuditLog;
use App\Models\Member;
use App\Models\Task;
use App\Models\WorkProgram;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(private readonly FinanceService $financeService)
    {
    }

    public function getSummary(): array
    {
        $totalActiveMembers = Member::where('status', 'active')->count();
        $totalInactiveMembers = Member::where('status', '!=', 'active')->count();

        $taskCountsByStatus = Task::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $statuses = [
            'Belum Dikerjakan',
            'Sedang Dikerjakan',
            'Menunggu Verifikasi',
            'Selesai',
        ];

        $tasksByStatus = [];
        foreach ($statuses as $status) {
            $tasksByStatus[$status] = (int) ($taskCountsByStatus[$status] ?? 0);
        }

        $totalTasks = array_sum($tasksByStatus);
        $completedTasks = $tasksByStatus['Selesai'];
        $overallTaskProgress = $totalTasks > 0
            ? round(($completedTasks / $totalTasks) * 100, 2)
            : 0.0;

        $workPrograms = WorkProgram::query()
            ->select('id', 'title', 'period_year', 'status', 'auto_progress', 'final_progress')
            ->withCount('tasks')
            ->orderByDesc('period_year')
            ->limit(10)
            ->get();

        $upcomingSchedules = ActivitySchedule::query()
            ->with('activity:id,title,status')
            ->where('start_datetime', '>=', now())
            ->orderBy('start_datetime')
            ->limit(5)
            ->get()
            ->map(fn ($schedule) => [
                'id' => $schedule->id,
                'activity_id' => $schedule->activity_id,
                'activity_title' => $schedule->activity?->title,
                'start_datetime' => $schedule->start_datetime?->toIso8601String(),
                'end_datetime' => $schedule->end_datetime?->toIso8601String(),
                'location' => $schedule->location,
            ]);

        $financeSummary = $this->financeService->summary();
        $totalIncome = $financeSummary['total_income'];
        $totalExpense = $financeSummary['total_expense'];
        $balance = $financeSummary['balance'];

        $recentAuditLogs = AuditLog::query()
            ->select('id', 'admin_id', 'role_name', 'action', 'module', 'target_id', 'created_at')
            ->latest('created_at')
            ->limit(10)
            ->get();

        return [
            'members' => [
                'active' => $totalActiveMembers,
                'inactive' => $totalInactiveMembers,
                'total' => $totalActiveMembers + $totalInactiveMembers,
            ],
            'work_programs' => [
                'total' => WorkProgram::count(),
                'items' => $workPrograms,
            ],
            'tasks' => [
                'total' => $totalTasks,
                'completed' => $completedTasks,
                'progress_percentage' => $overallTaskProgress,
                'by_status' => $tasksByStatus,
            ],
            'activities' => [
                'total' => Activity::count(),
                'upcoming_schedules' => $upcomingSchedules,
            ],
            'finance' => [
                'total_income' => round($totalIncome, 2),
                'total_expense' => round($totalExpense, 2),
                'balance' => $balance,
            ],
            'recent_activities' => $recentAuditLogs,
        ];
    }
}
