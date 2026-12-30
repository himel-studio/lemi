<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserInvitation;

class UserInvitationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function resend(User $user, UserInvitation $invitation): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, UserInvitation $invitation): bool
    {
        return $user->isAdmin();
    }
}
