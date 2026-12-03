<?php

namespace App\Reservations;

use App\Models\Reservation;

/** The only place that charges or forgets a card held for a booking. */
class NoShowPayments
{
    /** @return string the Stripe payment id */
    public function charge(Reservation $reservation): string
    {
        return $reservation->user->charge(
            (int) round($reservation->noShowFeeTotal() * 100),
            $reservation->stripe_payment_method,
            [
                'off_session' => true,
                'confirm' => true,
                'description' => "No-show fee, booking {$reservation->reference}",
                'metadata' => ['reservation' => $reservation->reference],
            ],
        )->id;
    }

    /** Remove the saved card from Stripe. */
    public function forget(Reservation $reservation): void
    {
        $reservation->user->stripe()->paymentMethods->detach($reservation->stripe_payment_method);
    }
}
