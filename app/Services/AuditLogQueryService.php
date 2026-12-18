<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class AuditLogQueryService
{
    public function list(array $filters = []): LengthAwarePaginator
    {
        return AuditLog::query()
            ->with('admin:id,name,email')
            ->when($filters['module'] ?? null, fn (Builder $q, $module) => $q->where('module', $module))
            ->when($filters['action'] ?? null, fn (Builder $q, $action) => $q->where('action', $action))
            ->when($filters['admin_id'] ?? null, fn (Builder $q, $adminId) => $q->where('admin_id', $adminId))
            ->when($filters['target_id'] ?? null, fn (Builder $q, $targetId) => $q->where('target_id', $targetId))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $q->where(function (Builder $inner) use ($search) {
                    $inner->where('action', 'like', '%' . $search . '%')
                        ->orWhere('module', 'like', '%' . $search . '%')
                        ->orWhere('role_name', 'like', '%' . $search . '%')
                        ->orWhere('target_id', 'like', '%' . $search . '%');
                });
            })
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    public function find(int $id): AuditLog
    {
        return AuditLog::query()
            ->with('admin:id,name,email')
            ->findOrFail($id);
    }
}
