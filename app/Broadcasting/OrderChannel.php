<?php

namespace App\Broadcasting;

use App\Models\Order;
use App\Models\User;

/** One order's news, for whoever may open its page. */
class OrderChannel
{
    public function join(User $user, string $number): bool
    {
        $order = Order::query()->where('number', $number)->first();

        return $order !== null && $user->can('view', $order);
    }
}
