<?php

namespace App\Support;

use App\Operations\Operations;

/**
 * Prices as people read them, with the currency sign set in Admin → Hours & delivery.
 * Only the sign changes: card payments are charged in CASHIER_CURRENCY.
 */
class Money
{
    /** "$" or "Rs". */
    public static function sign(): string
    {
        return trim((string) (app(Operations::class)->all()['currency'] ?? '$')) ?: '$';
    }

    /** "$12.50", "Rs 1,200.00" (a sign made of letters gets a space), "-$3.00". */
    public static function format(float|int|string|null $amount, int $decimals = 2): string
    {
        $amount = (float) $amount;
        $sign = self::sign();
        $gap = preg_match('/\p{L}$/u', $sign) ? ' ' : '';

        return ($amount < 0 ? '-' : '').$sign.$gap.number_format(abs($amount), $decimals);
    }
}
