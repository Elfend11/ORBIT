<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\Evaluation;
use App\Models\Report;
use App\Models\Task;
use App\Models\WorkProgram;
use App\Support\PrivateFile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ReportService
{
    public const SOURCES = ['work_programs', 'activities', 'tasks', 'evaluations', 'finance'];
    public const FORMATS = ['json', 'pdf', 'xlsx', 'docx'];

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly FinanceService $financeService,
        private readonly ReportExportService $reportExportService
    ) {
    }

    public function list(array $filters = []): LengthAwarePaginator
    {
        return Report::query()
            ->with('generator:id,name')
            ->when($filters['report_type'] ?? null, fn (Builder $q, $type) => $q->where('report_type', $type))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $q->where(function (Builder $inner) use ($search) {
                    $inner->where('title', 'like', '%' . $search . '%')
                        ->orWhere('report_type', 'like', '%' . $search . '%');
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    public function generate(array $data, Admin $admin): Report
    {
        $format = $data['format'] ?? 'json';
        if (! in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException('Format laporan tidak didukung.');
        }

        $sources = $data['sources'] ?? self::SOURCES;
        $filters = [
            'date_from' => $data['date_from'] ?? null,
            'date_to' => $data['date_to'] ?? null,
            'work_program_id' => $data['work_program_id'] ?? null,
            'activity_id' => $data['activity_id'] ?? null,
        ];

        $payload = $this->collectData($sources, $filters);
        $payload['meta'] = [
            'title' => $data['title'],
            'report_type' => $data['report_type'],
            'sources' => $sources,
            'filters' => $filters,
            'generated_at' => now()->toIso8601String(),
            'generated_by' => ['id' => $admin->id, 'name' => $admin->name],
        ];

        if ($format === 'json') {
            $contents = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            if ($contents === false) {
                throw new RuntimeException('Konten laporan JSON gagal disusun.');
            }
        } else {
            $contents = $this->reportExportService->export($payload, $format);
        }

        $path = 'reports/' . now()->format('Y/m') . '/' . Str::uuid()->toString() . '.' . $format;
        PrivateFile::putContents($path, $contents);

        try {
            return DB::transaction(function () use ($data, $path, $payload, $admin, $format) {
                $report = Report::create([
                    'title' => $data['title'],
                    'report_type' => $data['report_type'],
                    'format' => $format,
                    'file_path' => $path,
                    'parameters' => [
                        'sources' => $payload['meta']['sources'],
                        'filters' => $payload['meta']['filters'],
                        'summary' => $payload['summary'],
                        'schema_version' => 1,
                    ],
                    'generated_by' => $admin->id,
                ]);

                $this->auditLogService->record(
                    $admin,
                    'generate_report',
                    'reports',
                    $report->id,
                    null,
                    [
                        'title' => $report->title,
                        'report_type' => $report->report_type,
                        'format' => $report->format,
                        'file_path' => $report->file_path,
                        'sources' => $payload['meta']['sources'],
                    ]
                );

                return $this->loadRelations($report);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    public function update(Report $report, array $data, Admin $admin): Report
    {
        return DB::transaction(function () use ($report, $data, $admin) {
            $old = $report->toArray();
            $report->update($data);

            $this->auditLogService->record(
                $admin,
                'update_report',
                'reports',
                $report->id,
                $old,
                $report->fresh()->toArray()
            );

            return $this->loadRelations($report->fresh());
        });
    }

    public function delete(Report $report, Admin $admin): void
    {
        $path = $report->file_path;

        DB::transaction(function () use ($report, $admin) {
            $old = $report->toArray();
            $report->delete();

            $this->auditLogService->record(
                $admin,
                'delete_report',
                'reports',
                $old['id'],
                $old,
                null
            );
        });

        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }

    public function downloadPath(Report $report): string
    {
        if (! $report->file_path) {
            throw new RuntimeException('Laporan tidak memiliki file arsip.');
        }

        $path = PrivateFile::path($report->file_path);
        if (! is_file($path)) {
            throw new RuntimeException('File laporan tidak ditemukan di penyimpanan.');
        }

        return $path;
    }

    public function downloadName(Report $report): string
    {
        $extension = strtolower(pathinfo((string) $report->file_path, PATHINFO_EXTENSION))
            ?: ($report->format ?: 'json');
        $title = trim((string) $report->title);
        $baseName = $title !== '' ? $title : 'laporan';
        $fallback = 'laporan.' . $extension;

        return PrivateFile::downloadName($baseName . '.' . $extension, $fallback);
    }

    public function loadRelations(Report $report): Report
    {
        return $report->load('generator:id,name');
    }

    private function collectData(array $sources, array $filters): array
    {
        $payload = [
            'summary' => [],
            'data' => [],
        ];

        foreach ($sources as $source) {
            $payload['data'][$source] = match ($source) {
                'work_programs' => $this->workPrograms($filters),
                'activities' => $this->activities($filters),
                'tasks' => $this->tasks($filters),
                'evaluations' => $this->evaluations($filters),
                'finance' => $this->financeService->summary([
                    'date_from' => $filters['date_from'] ?? null,
                    'date_to' => $filters['date_to'] ?? null,
                    'activity_id' => $filters['activity_id'] ?? null,
                ]),
            };
        }

        foreach ($payload['data'] as $source => $data) {
            $payload['summary'][$source] = match ($source) {
                'finance' => [
                    'total_income' => $data['total_income'],
                    'total_expense' => $data['total_expense'],
                    'balance' => $data['balance'],
                    'transactions_count' => $data['transactions_count'],
                ],
                default => ['count' => count($data)],
            };
        }

        return $payload;
    }

    private function workPrograms(array $filters): array
    {
        return WorkProgram::query()
            ->select('id', 'title', 'period_year', 'status', 'auto_progress', 'final_progress')
            ->withCount('tasks')
            ->when($filters['work_program_id'] ?? null, fn (Builder $q, $id) => $q->where('id', $id))
            ->orderByDesc('period_year')
            ->get()
            ->toArray();
    }

    private function activities(array $filters): array
    {
        return Activity::query()
            ->select('id', 'work_program_id', 'title', 'description', 'location', 'status', 'is_public')
            ->with(['workProgram:id,title', 'schedules:id,activity_id,start_datetime,end_datetime,location'])
            ->when($filters['activity_id'] ?? null, fn (Builder $q, $id) => $q->where('id', $id))
            ->when($filters['work_program_id'] ?? null, fn (Builder $q, $id) => $q->where('work_program_id', $id))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $date) => $q->whereHas('schedules', fn (Builder $s) => $s->whereDate('start_datetime', '>=', $date)))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $date) => $q->whereHas('schedules', fn (Builder $s) => $s->whereDate('start_datetime', '<=', $date)))
            ->orderByDesc('id')
            ->get()
            ->toArray();
    }

    private function tasks(array $filters): array
    {
        return Task::query()
            ->select('id', 'work_program_id', 'title', 'status', 'due_date')
            ->with('workProgram:id,title')
            ->when($filters['work_program_id'] ?? null, fn (Builder $q, $id) => $q->where('work_program_id', $id))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $date) => $q->whereDate('due_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $date) => $q->whereDate('due_date', '<=', $date))
            ->orderByDesc('id')
            ->get()
            ->toArray();
    }

    private function evaluations(array $filters): array
    {
        return Evaluation::query()
            ->select('id', 'work_program_id', 'activity_id', 'results', 'obstacles', 'solutions', 'recommendations', 'created_at')
            ->with([
                'workProgram:id,title',
                'activity:id,title',
            ])
            ->when($filters['work_program_id'] ?? null, fn (Builder $q, $id) => $q->where('work_program_id', $id))
            ->when($filters['activity_id'] ?? null, fn (Builder $q, $id) => $q->where('activity_id', $id))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))
            ->orderByDesc('id')
            ->get()
            ->toArray();
    }
}
