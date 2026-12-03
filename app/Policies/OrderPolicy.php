<?php

namespace App\Policies;

use App\Enums\Ability;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    /** Customers see their own orders; whoever manages orders sees all of them.
     *  The kitchen works from its own display, which leaves out addresses and prices. */
    public function view(User $user, Order $order): bool
    {
        return $order->user_id === $user->id || $this->viewAny($user);
    }

    public function viewAny(User $user): bool
    {
        return $user->can(Ability::OrdersManage->value);
    }

    public function create(User $user): bool
    {
        return false;
    }

    /** Moving an order through the kitchen and out the door. */
    public function update(User $user, Order $order): bool
    {
        return $user->can(Ability::OrdersManage->value);
    }

    public function cancel(User $user, Order $order): bool
    {
        return $user->can(Ability::OrdersManage->value);
    }

    /** Giving money back, all or part. */
    public function refund(User $user, ?Order $order = null): bool
    {
        return $user->can(Ability::OrdersManage->value) && $user->can(Ability::RefundsIssue->value);
    }

    public function delete(User $user, Order $order): bool
    {
        return false;
    }

    /** Customers rate their own finished orders. */
    public function rate(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }
}
