<?php

namespace App\Support;

class Payments
{
    /**
     * The only way to pay online: cards, which include Apple Pay and Google Pay. Other methods
     * switched on in the Stripe dashboard (Amazon Pay, Klarna, Link, ...) are never offered:
     * some confirm minutes later, and the kitchen starts only once an order is paid.
     */
    public const METHODS = ['card'];

    /** Card payments (and Apple / Google Pay) need Stripe keys in .env. */
    public static function cardEnabled(): bool
    {
        return filled(config('cashier.key')) && filled(config('cashier.secret'));
    }
}
