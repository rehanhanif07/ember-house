<?php

namespace App\Enums;

enum PromoType: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';
    case FreeDelivery = 'free_delivery';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Percent off',
            self::Fixed => 'Amount off',
            self::FreeDelivery => 'Free delivery',
        };
    }
}
