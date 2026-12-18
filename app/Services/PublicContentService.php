<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\PublicContent;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PublicContentService
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function list(array $filters = []): LengthAwarePaginator
    {
        return PublicContent::query()
            ->with('updater:id,name')
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($filters['search'] ?? null, function (Builder $q, $search) {
                $q->where(function (Builder $inner) use ($search) {
                    $inner->where('title', 'like', '%' . $search . '%')
                        ->orWhere('slug', 'like', '%' . $search . '%')
                        ->orWhere('content', 'like', '%' . $search . '%');
                });
            })
            ->latest('updated_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    public function create(array $data, Admin $admin): PublicContent
    {
        return DB::transaction(function () use ($data, $admin) {
            $content = PublicContent::create([
                ...$data,
                'updated_by' => $admin->id,
            ]);

            $this->auditLogService->record(
                $admin,
                'create',
                'public_contents',
                $content->id,
                null,
                $content->toArray()
            );

            return $content->load('updater:id,name');
        });
    }

    public function update(PublicContent $content, array $data, Admin $admin): PublicContent
    {
        return DB::transaction(function () use ($content, $data, $admin) {
            $old = $content->toArray();
            $content->update([
                ...$data,
                'updated_by' => $admin->id,
            ]);

            $this->auditLogService->record(
                $admin,
                'update',
                'public_contents',
                $content->id,
                $old,
                $content->fresh()->toArray()
            );

            return $content->fresh()->load('updater:id,name');
        });
    }

    public function delete(PublicContent $content, Admin $admin): void
    {
        DB::transaction(function () use ($content, $admin) {
            $old = $content->toArray();
            $content->delete();

            $this->auditLogService->record(
                $admin,
                'delete',
                'public_contents',
                $old['id'],
                $old,
                null
            );
        });
    }

    public function loadRelations(PublicContent $content): PublicContent
    {
        return $content->load('updater:id,name');
    }
}
