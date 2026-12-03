<?php

namespace App\Policies;

use App\Enums\Ability;
use App\Models\ContactMessage;
use App\Models\User;

/** Messages hold contact details, so they follow the Customers permission. */
class ContactMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Ability::CustomersManage->value);
    }

    public function view(User $user, ContactMessage $message): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    /** Marking it as done. */
    public function update(User $user, ContactMessage $message): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, ContactMessage $message): bool
    {
        return false;
    }
}
