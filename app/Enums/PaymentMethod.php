<?php

namespace App\Enums;

enum PaymentMethod: string
{
    /** Card, Apple Pay or Google Pay through Stripe. */
    case Card = 'card';
    /** Cash to the rider, or at the counter for pickup. */
    case Cash = 'cash';

    public function label(Fulfilment $fulfilment): string
    {
        return match ($this) {
            self::Card => 'Card',
            self::Cash => $fulfilment === Fulfilment::Pickup ? 'Pay at pickup' : 'Cash on delivery',
        };
    }
}
