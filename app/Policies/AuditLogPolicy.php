<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\AuditLog;

class AuditLogPolicy
{
    public function viewAny(Admin $admin): bool
    {
        return $admin->is_active && ($admin->isKetua() || $admin->isSekretaris());
    }

    public function view(Admin $admin, AuditLog $auditLog): bool
    {
        return $admin->is_active && ($admin->isKetua() || $admin->isSekretaris());
    }

    public function update(Admin $admin, AuditLog $auditLog): bool
    {
        return false;
    }

    public function delete(Admin $admin, AuditLog $auditLog): bool
    {
        return false;
    }
}
