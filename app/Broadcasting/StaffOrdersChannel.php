<?php

namespace App\Broadcasting;

use App\Enums\Ability;
use App\Models\User;

/** Every order's news, for the staff screens. */
class StaffOrdersChannel
{
    public function join(User $user): bool
    {
        return $user->can(Ability::OrdersManage->value)
            || $user->can(Ability::KitchenView->value)
            || $user->can(Ability::MenuSoldOut->value);
    }
}
