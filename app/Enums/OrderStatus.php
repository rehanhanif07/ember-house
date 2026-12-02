<?php

namespace App\Enums;

enum OrderStatus: string
{
    /** Card order waiting for the customer to finish paying. */
    case AwaitingPayment = 'awaiting_payment';
    case Received = 'received';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case OutForDelivery = 'out_for_delivery';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Awaiting payment',
            self::Received => 'Order received',
            self::Preparing => 'Preparing',
            self::Ready => 'Ready',
            self::OutForDelivery => 'On the way',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }
}
