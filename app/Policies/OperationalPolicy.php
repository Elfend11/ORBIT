<?php

namespace App\Policies;

use App\Models\Admin;

class OperationalPolicy
{
    public function viewAny(Admin $admin): bool
    {
        return $admin->is_active && ($admin->isKetua() || $admin->isSekretaris());
    }

    public function view(Admin $admin, mixed $target = null): bool
    {
        return $this->viewAny($admin);
    }

    public function create(Admin $admin): bool
    {
        return $admin->is_active && $admin->isSekretaris();
    }

    public function update(Admin $admin, mixed $target = null): bool
    {
        return $admin->is_active && $admin->isSekretaris();
    }

    public function delete(Admin $admin, mixed $target = null): bool
    {
        return $admin->is_active && $admin->isSekretaris();
    }
}
