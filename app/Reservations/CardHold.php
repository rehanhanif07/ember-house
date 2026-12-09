<?php

namespace App\Reservations;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Notifications\NoShowFeeCharged;
use App\Notifications\ReservationConfirmed;
use App\Support\Payments;
use Laravel\Cashier\Exceptions\IncompletePayment;
use RuntimeException;
use Stripe\Exception\CardException;
use Stripe\Exception\InvalidRequestException;
use Stripe\SetupIntent;
use Throwable;

/**
 * Card holds for bigger groups. The card is saved with Stripe (a SetupIntent):
 * nothing is charged unless the team marks a no-show and charges the fee.
 */
class CardHold
{
    public function __construct(private NoShowPayments $payments) {}

    /** Holds only apply when Stripe is set up; without it, groups book without one. */
    public static function requiredFor(int $partySize): bool
    {
        $rules = app(BookingRules::class);

        return Payments::cardEnabled() && $rules->get('card_hold') && $partySize >= (int) $rules->get('card_hold_from');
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
            // A card, so a no-show fee can be charged to it later.
            'payment_method_types' => Payments::METHODS,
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

    /**
     * Charge the no-show fee to the held card. Returns the Stripe payment id.
     *
     * @throws RuntimeException
     */
    public function chargeNoShow(Reservation $reservation): string
    {
        if (! Payments::cardEnabled()) {
            throw new RuntimeException('Stripe isn’t connected, so the fee can’t be charged.');
        }

        // Claimed first, so a double click or a second person can't charge twice.
        $claimed = $reservation->refresh()->canChargeNoShowFee()
            && Reservation::query()->whereKey($reservation->id)->whereNull('no_show_charged_at')->update(['no_show_charged_at' => now()]) === 1;

        if (! $claimed) {
            throw new RuntimeException('This booking has no card hold to charge.');
        }

        try {
            $id = $this->payments->charge($reservation);
        } catch (CardException|InvalidRequestException|IncompletePayment $e) {
            // A clear no: it can be tried again.
            report($e);
            Reservation::query()->whereKey($reservation->id)->update(['no_show_charged_at' => null]);

            throw new RuntimeException('The card couldn’t be charged: '.$e->getMessage(), previous: $e);
        } catch (Throwable $e) {
            report($e);

            throw new RuntimeException('Stripe didn’t answer, so we don’t know if the fee was charged. Check this guest in Stripe before doing anything else.', previous: $e);
        }

        Reservation::query()->whereKey($reservation->id)->update(['no_show_charge_id' => $id]);
        $reservation->refresh();
        rescue(fn () => $reservation->user->email ? $reservation->user->notify(new NoShowFeeCharged($reservation)) : null);

        return $id;
    }

    /** Let the card go without charging it. Also used to waive a no-show fee. */
    public function release(Reservation $reservation): void
    {
        $reservation->refresh();

        if (! $reservation->hasCardHold() || $reservation->no_show_charged_at !== null) {
            throw new RuntimeException('This booking has no card hold to release.');
        }

        // Best effort: without its id we can't charge the card, even if Stripe still has it.
        rescue(fn () => $this->payments->forget($reservation));
        $reservation->forceFill(['card_hold' => 'released', 'stripe_payment_method' => null])->save();
    }
}
