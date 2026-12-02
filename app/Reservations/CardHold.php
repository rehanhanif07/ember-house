<?php

namespace App\Reservations;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Notifications\ReservationConfirmed;
use App\Support\Payments;
use RuntimeException;
use Stripe\SetupIntent;

/**
 * Card holds for bigger groups. The card is saved with Stripe (a SetupIntent):
 * nothing is charged unless the team marks a no-show and charges the fee.
 */
class CardHold
{
    /** Holds only apply when Stripe is set up; without it, groups book without one. */
    public static function requiredFor(int $partySize): bool
    {
        return Payments::cardEnabled() && $partySize >= (int) config('ember.reservations.card_hold_from');
    }

    /** Client secret for Stripe's Payment Element in setup mode. */
    public function clientSecret(Reservation $reservation): string
    {
        $user = $reservation->user;

        if ($reservation->stripe_setup_intent) {
            $intent = $user->stripe()->setupIntents->retrieve($reservation->stripe_setup_intent);

            if ($intent->status !== SetupIntent::STATUS_CANCELED) {
                return $intent->client_secret;
            }
        }

        $user->createOrGetStripeCustomer();
        $intent = $user->createSetupIntent([
            'usage' => 'off_session',
            'metadata' => ['reservation' => $reservation->reference],
        ]);
        $reservation->forceFill(['stripe_setup_intent' => $intent->id])->save();

        return $intent->client_secret;
    }

    /** After Stripe sends the guest back: confirm the booking if the card was saved. */
    public function complete(Reservation $reservation): bool
    {
        if ($reservation->status !== ReservationStatus::AwaitingCard || ! $reservation->stripe_setup_intent) {
            return $reservation->status === ReservationStatus::Confirmed;
        }

        $stripe = $reservation->user->stripe();
        $intent = $stripe->setupIntents->retrieve($reservation->stripe_setup_intent);

        if ($intent->status !== SetupIntent::STATUS_SUCCEEDED) {
            return false;
        }

        $method = $stripe->paymentMethods->retrieve((string) $intent->payment_method);
        $label = $method->card
            ? ucfirst((string) $method->card->brand).' ending '.$method->card->last4
            : ucfirst(str_replace('_', ' ', (string) $method->type));

        $reservation->forceFill([
            'status' => ReservationStatus::Confirmed,
            'card_hold' => 'held',
            'stripe_payment_method' => $method->id,
            'card_label' => $label,
        ])->save();

        $reservation->user->notify(new ReservationConfirmed($reservation));

        return true;
    }

    /** Charge the no-show fee to the held card. Returns the Stripe payment id. */
    public function chargeNoShow(Reservation $reservation): string
    {
        if (! $reservation->canChargeNoShowFee()) {
            throw new RuntimeException('This booking has no card hold to charge.');
        }

        $payment = $reservation->user->charge(
            (int) round($reservation->noShowFeeTotal() * 100),
            $reservation->stripe_payment_method,
            [
                'off_session' => true,
                'confirm' => true,
                'description' => "No-show fee, booking {$reservation->reference}",
                'metadata' => ['reservation' => $reservation->reference],
            ],
        );

        $reservation->forceFill(['no_show_charged_at' => now(), 'no_show_charge_id' => $payment->id])->save();

        return $payment->id;
    }
}
