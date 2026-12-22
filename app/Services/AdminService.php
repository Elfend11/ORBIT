<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Role;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminService
{
    public function __construct(private readonly AuditLogService $auditLogService)
    {
    }

    public function list(array $filters = []): LengthAwarePaginator
    {
        return Admin::query()
            ->with('role:id,name,display_name')
            ->when($filters['role'] ?? null, function (Builder $q, string $role) {
                $q->whereHas('role', fn (Builder $r) => $r->where('name', $role));
            })
            ->when(array_key_exists('is_active', $filters) && $filters['is_active'] !== null, function (Builder $q) use ($filters) {
                $q->where('is_active', (bool) $filters['is_active']);
            })
            ->when($filters['search'] ?? null, function (Builder $q, string $search) {
                $q->where(function (Builder $inner) use ($search) {
                    $inner->where('name', 'like', '%' . $search . '%')
                        ->orWhere('email', 'like', '%' . $search . '%');
                });
            })
            ->orderBy('name')
            ->paginate((int) ($filters['per_page'] ?? 15));
    }

    public function find(Admin $admin): Admin
    {
        return $admin->load('role:id,name,display_name');
    }

    public function create(array $data, Admin $actor): Admin
    {
        return DB::transaction(function () use ($data, $actor) {
            $role = $this->resolveRole($data['role']);

            $admin = Admin::create([
                'role_id' => $role->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->auditLogService->record(
                $actor,
                'create',
                'admins',
                $admin->id,
                null,
                $this->auditPayload($admin->fresh('role'))
            );

            return $admin->fresh('role:id,name,display_name');
        });
    }

    public function update(Admin $target, array $data, Admin $actor): Admin
    {
        return DB::transaction(function () use ($target, $data, $actor) {
            $locked = Admin::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $locked->load('role');

            $old = $this->auditPayload($locked);
            $payload = [];

            if (array_key_exists('name', $data)) {
                $payload['name'] = $data['name'];
            }
            if (array_key_exists('email', $data)) {
                $payload['email'] = $data['email'];
            }
            if (array_key_exists('role', $data)) {
                $newRole = $this->resolveRole($data['role']);

                if ((int) $newRole->id !== (int) $locked->role_id) {
                    if ((int) $actor->id === (int) $locked->id) {
                        throw new RuntimeException('Anda tidak dapat mengubah peran akun sendiri.');
                    }

                    $this->assertAnotherActiveSecretaryExists(
                        $locked,
                        'Perubahan peran ditolak karena sistem harus memiliki minimal satu Sekretaris aktif.'
                    );
                }

                $payload['role_id'] = $newRole->id;
            }

            $passwordChanged = false;
            if (! empty($data['password'])) {
                $payload['password'] = $data['password'];
                $passwordChanged = true;
            }

            if ($payload !== []) {
                $locked->update($payload);
            }

            $new = $this->auditPayload($locked->fresh('role'));
            if ($passwordChanged) {
                $new['password_changed'] = true;
            }

            $this->auditLogService->record($actor, 'update', 'admins', $locked->id, $old, $new);

            return $locked->fresh('role:id,name,display_name');
        });
    }

    public function deactivate(Admin $target, Admin $actor): Admin
    {
        return DB::transaction(function () use ($target, $actor) {
            $locked = Admin::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ((int) $actor->id === (int) $locked->id) {
                throw new RuntimeException('Anda tidak dapat menonaktifkan akun sendiri.');
            }

            if (! $locked->is_active) {
                throw new RuntimeException('Akun admin sudah nonaktif.');
            }

            $locked->load('role');
            $this->assertAnotherActiveSecretaryExists(
                $locked,
                'Sekretaris aktif terakhir tidak dapat dinonaktifkan. Tambahkan atau aktifkan Sekretaris lain terlebih dahulu.'
            );

            $old = $this->auditPayload($locked);
            $locked->update(['is_active' => false]);
            $new = $this->auditPayload($locked->fresh('role'));

            $this->auditLogService->record($actor, 'deactivate', 'admins', $locked->id, $old, $new);

            return $locked->fresh('role:id,name,display_name');
        });
    }

    public function activate(Admin $target, Admin $actor): Admin
    {
        return DB::transaction(function () use ($target, $actor) {
            $locked = Admin::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if ((int) $actor->id === (int) $locked->id) {
                throw new RuntimeException('Anda tidak dapat mengaktifkan akun sendiri.');
            }

            if ($locked->is_active) {
                throw new RuntimeException('Akun admin sudah aktif.');
            }

            $old = $this->auditPayload($locked->load('role'));
            $locked->update(['is_active' => true]);
            $new = $this->auditPayload($locked->fresh('role'));

            $this->auditLogService->record($actor, 'activate', 'admins', $locked->id, $old, $new);

            return $locked->fresh('role:id,name,display_name');
        });
    }

    /**
     * Serialize changes that can remove Secretary capacity and reject the last active Secretary.
     * The shared role row lock keeps concurrent deactivations/role changes from both observing
     * another active Secretary and then committing a zero-Secretary state on InnoDB.
     */
    private function assertAnotherActiveSecretaryExists(Admin $target, string $message): void
    {
        if (! $target->is_active || ! $target->isSekretaris()) {
            return;
        }

        Role::query()->whereKey($target->role_id)->lockForUpdate()->firstOrFail();

        $otherActiveSecretaries = Admin::query()
            ->where('role_id', $target->role_id)
            ->where('id', '!=', $target->id)
            ->where('is_active', true)
            ->lockForUpdate()
            ->pluck('id');

        if ($otherActiveSecretaries->isEmpty()) {
            throw new RuntimeException($message);
        }
    }

    private function resolveRole(string $roleName): Role
    {
        $role = Role::where('name', $roleName)->first();

        if (! $role) {
            throw new RuntimeException('Peran admin tidak valid.');
        }

        return $role;
    }

    private function auditPayload(Admin $admin): array
    {
        return [
            'id' => $admin->id,
            'role_id' => $admin->role_id,
            'role' => $admin->role?->name,
            'name' => $admin->name,
            'email' => $admin->email,
            'is_active' => (bool) $admin->is_active,
        ];
    }
}
