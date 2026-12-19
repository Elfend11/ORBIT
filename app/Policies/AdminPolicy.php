<?php

namespace App\Policies;

use App\Models\Admin;

class AdminPolicy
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

    public function deactivate(Admin $actor, Admin $target): bool
    {
        if (! $actor->is_active || $actor->id === $target->id) {
            return false;
        }

        if ($actor->isKetua()) {
            return $target->isSekretaris();
        }

        return $actor->isSekretaris();
    }

    public function activate(Admin $actor, Admin $target): bool
    {
        if (! $actor->is_active || $actor->id === $target->id) {
            return false;
        }

        return $actor->isSekretaris();
    }
}
