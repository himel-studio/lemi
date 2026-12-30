<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isStaff();
    }

    public function view(User $user, User $target): bool
    {
        return $user->isAdmin() || $user->isStaff() || $user->is($target);
    }

    public function update(User $user, User $target): bool
    {
        return $user->isAdmin();
    }

    public function updateRole(User $user, User $target): bool
    {
        return $user->isAdmin();
    }

    public function toggleStatus(User $user, User $target): bool
    {
        if ($user->isAdmin()) {
            return ! $user->is($target);
        }

        if ($user->isStaff()) {
            return $target->isUser();
        }

        return false;
    }
}
