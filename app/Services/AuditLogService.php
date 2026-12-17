<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\AuditLog;

class AuditLogService
{
    public function record(
        Admin $admin,
        string $action,
        string $module,
        ?int $targetId = null,
        ?array $oldValues = null,
        ?array $newValues = null
    ): AuditLog {
        return AuditLog::create([
            'admin_id' => $admin->id,
            'role_name' => $admin->role?->name ?? 'unknown',
            'action' => $action,
            'module' => $module,
            'target_id' => $targetId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'created_at' => now(),
        ]);
    }
}
