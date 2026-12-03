<?php

namespace App\Policies;

use App\Enums\Ability;
use App\Models\User;

/** Opening the team list. The changes themselves are checked again in App\Team\TeamRoster. */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Ability::TeamManage->value);
    }

    public function view(User $user, User $member): bool
    {
        return $user->can(Ability::TeamManage->value);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, User $member): bool
    {
        return false;
    }

    public function delete(User $user, User $member): bool
    {
        return false;
    }
}
