<?php

namespace App\Support;

class Payments
{
    /** Card payments (and Apple / Google Pay) need Stripe keys in .env. */
    public static function cardEnabled(): bool
    {
        return filled(config('cashier.key')) && filled(config('cashier.secret'));
    }
}
