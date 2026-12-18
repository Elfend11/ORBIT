<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Evaluation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class EvaluationService
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function list(array $filters = []): LengthAwarePaginator
    {
        return Evaluation::query()
            ->with([
                'workProgram:id,title,period_year,status',
                'activity:id,title,status',
                'creator:id,name',
            ])
            ->when($filters['work_program_id'] ?? null, fn (Builder $q, $id) => $q->where('work_program_id', $id))
            ->when($filters['activity_id'] ?? null, fn (Builder $q, $id) => $q->where('activity_id', $id))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $q->where(function (Builder $inner) use ($search) {
                    $inner->where('results', 'like', '%' . $search . '%')
                        ->orWhere('obstacles', 'like', '%' . $search . '%')
                        ->orWhere('solutions', 'like', '%' . $search . '%')
                        ->orWhere('recommendations', 'like', '%' . $search . '%');
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    public function create(array $data, Admin $admin): Evaluation
    {
        $this->assertHasTarget($data);

        return DB::transaction(function () use ($data, $admin) {
            $evaluation = Evaluation::create([
                ...$data,
                'created_by' => $admin->id,
            ]);

            $this->auditLogService->record(
                $admin,
                'create',
                'evaluations',
                $evaluation->id,
                null,
                $evaluation->toArray()
            );

            return $this->loadRelations($evaluation);
        });
    }

    public function update(Evaluation $evaluation, array $data, Admin $admin): Evaluation
    {
        $merged = array_merge([
            'work_program_id' => $evaluation->work_program_id,
            'activity_id' => $evaluation->activity_id,
        ], $data);
        $this->assertHasTarget($merged);

        return DB::transaction(function () use ($evaluation, $data, $admin) {
            $old = $evaluation->toArray();
            $evaluation->update($data);

            $this->auditLogService->record(
                $admin,
                'update',
                'evaluations',
                $evaluation->id,
                $old,
                $evaluation->fresh()->toArray()
            );

            return $this->loadRelations($evaluation->fresh());
        });
    }

    public function delete(Evaluation $evaluation, Admin $admin): void
    {
        DB::transaction(function () use ($evaluation, $admin) {
            $old = $evaluation->toArray();
            $evaluation->delete();

            $this->auditLogService->record(
                $admin,
                'delete',
                'evaluations',
                $old['id'],
                $old,
                null
            );
        });
    }

    public function loadRelations(Evaluation $evaluation): Evaluation
    {
        return $evaluation->load([
            'workProgram:id,title,period_year,status',
            'activity:id,title,status',
            'creator:id,name',
        ]);
    }

    private function assertHasTarget(array $data): void
    {
        $hasWorkProgram = ! empty($data['work_program_id']);
        $hasActivity = ! empty($data['activity_id']);

        if (! $hasWorkProgram && ! $hasActivity) {
            throw new RuntimeException('Evaluasi harus dikaitkan dengan program kerja dan/atau kegiatan.');
        }
    }
}
