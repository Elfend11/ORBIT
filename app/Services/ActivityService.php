<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Admin;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ActivityService
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function list(int $perPage = 15): LengthAwarePaginator
    {
        return Activity::with(['workProgram:id,title', 'schedules', 'responsibles:id,full_name'])
            ->latest('id')
            ->paginate($perPage);
    }

    public function create(array $data, Admin $admin): Activity
    {
        return DB::transaction(function () use ($data, $admin) {
            $activity = Activity::create(collect($data)->except(['schedules', 'responsible_ids'])->toArray());

            if (! empty($data['schedules'])) {
                foreach ($data['schedules'] as $schedule) {
                    $activity->schedules()->create($schedule);
                }
            }

            if (! empty($data['responsible_ids'])) {
                $activity->responsibles()->sync($data['responsible_ids']);
            }

            $this->auditLogService->record($admin, 'create', 'activities', $activity->id, null, $activity->toArray());

            return $activity->load(['schedules', 'responsibles:id,full_name']);
        });
    }

    public function update(Activity $activity, array $data, Admin $admin): Activity
    {
        return DB::transaction(function () use ($activity, $data, $admin) {
            $old = $activity->toArray();
            $activity->update(collect($data)->except(['schedules', 'responsible_ids'])->toArray());

            if (array_key_exists('schedules', $data)) {
                $activity->schedules()->delete();
                foreach ($data['schedules'] ?? [] as $schedule) {
                    $activity->schedules()->create($schedule);
                }
            }

            if (array_key_exists('responsible_ids', $data)) {
                $activity->responsibles()->sync($data['responsible_ids'] ?? []);
            }

            $this->auditLogService->record($admin, 'update', 'activities', $activity->id, $old, $activity->toArray());

            return $activity->load(['schedules', 'responsibles:id,full_name']);
        });
    }

    public function delete(Activity $activity, Admin $admin): void
    {
        if ($activity->lpjDocuments()->exists() || $activity->financialTransactions()->exists()
            || $activity->evaluations()->exists()) {
            throw new RuntimeException('Kegiatan tidak dapat dihapus karena memiliki dokumen LPJ, transaksi keuangan, atau evaluasi.');
        }

        DB::transaction(function () use ($activity, $admin) {
            $old = $activity->toArray();
            $activity->delete();
            $this->auditLogService->record($admin, 'delete', 'activities', $old['id'], $old, null);
        });
    }
}
