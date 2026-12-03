<?php

use App\Broadcasting\OrderChannel;
use App\Broadcasting\StaffOrdersChannel;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('orders', StaffOrdersChannel::class);
Broadcast::channel('order.{number}', OrderChannel::class);
