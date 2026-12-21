<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Position;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PositionService
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function list(): Collection
    {
        return Position::orderBy('level')->get();
    }

    public function create(array $data, Admin $admin): Position
    {
        return DB::transaction(function () use ($data, $admin) {
            $position = Position::create($data);
            $this->auditLogService->record($admin, 'create', 'positions', $position->id, null, $position->toArray());

            return $position;
        });
    }

    public function update(Position $position, array $data, Admin $admin): Position
    {
        return DB::transaction(function () use ($position, $data, $admin) {
            $old = $position->toArray();
            $position->update($data);
            $this->auditLogService->record($admin, 'update', 'positions', $position->id, $old, $position->fresh()->toArray());

            return $position->fresh();
        });
    }

    public function delete(Position $position, Admin $admin): void
    {
        if ($position->members()->exists()) {
            throw new RuntimeException('Jabatan tidak dapat dihapus karena masih digunakan anggota.');
        }

        DB::transaction(function () use ($position, $admin) {
            $old = $position->toArray();
            $position->delete();
            $this->auditLogService->record($admin, 'delete', 'positions', $old['id'], $old, null);
        });
    }
}
