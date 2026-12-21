<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Division;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DivisionService
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function list(): Collection
    {
        return Division::orderBy('name')->get();
    }

    public function create(array $data, Admin $admin): Division
    {
        return DB::transaction(function () use ($data, $admin) {
            $division = Division::create($data);
            $this->auditLogService->record($admin, 'create', 'divisions', $division->id, null, $division->toArray());

            return $division;
        });
    }

    public function update(Division $division, array $data, Admin $admin): Division
    {
        return DB::transaction(function () use ($division, $data, $admin) {
            $old = $division->toArray();
            $division->update($data);
            $this->auditLogService->record($admin, 'update', 'divisions', $division->id, $old, $division->fresh()->toArray());

            return $division->fresh();
        });
    }

    public function delete(Division $division, Admin $admin): void
    {
        try {
            DB::transaction(function () use ($division, $admin) {
                $locked = Division::query()->whereKey($division->id)->lockForUpdate()->firstOrFail();

                if ($locked->members()->exists()) {
                    throw new RuntimeException('Divisi tidak dapat dihapus karena masih memiliki anggota.');
                }

                if ($locked->workPrograms()->exists()) {
                    throw new RuntimeException('Divisi tidak dapat dihapus karena masih digunakan oleh program kerja.');
                }

                $old = $locked->toArray();
                $locked->delete();
                $this->auditLogService->record($admin, 'delete', 'divisions', $old['id'], $old, null);
            });
        } catch (QueryException $e) {
            if ($this->isForeignKeyConstraintViolation($e)) {
                throw new RuntimeException('Divisi tidak dapat dihapus karena masih digunakan oleh anggota atau program kerja.');
            }

            throw $e;
        }
    }

    private function isForeignKeyConstraintViolation(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? '');
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = $exception->getMessage();

        return $sqlState === '23000'
            || $driverCode === 1451
            || str_contains($message, 'foreign key constraint')
            || str_contains($message, 'FOREIGN KEY constraint failed');
    }
}
