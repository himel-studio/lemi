<?php

namespace App\Policies;

use App\Models\User;

class SessionPolicy
{
    public function viewOwn(User $user): bool
    {
        return $user->is_active;
    }

    public function revokeOwn(User $user): bool
    {
        return $user->is_active;
    }

    public function viewForUser(User $user, User $target): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isStaff() && $target->isUser();
    }

    public function revokeForUser(User $user, User $target): bool
    {
        return $user->isAdmin();
    }
}
