<?php

namespace App\Payments;

use App\Models\User;
use App\Support\Payments;
use Laravel\Cashier\PaymentMethod;
use Throwable;

/**
 * Cards customers saved with Stripe. Only Stripe has the card numbers; we see the brand,
 * the last 4 digits and the expiry. Cards are saved from Stripe's own payment form.
 */
class SavedCards
{
    /**
     * Lets Stripe's payment form show the customer's saved cards and a "save for next time"
     * box. Null when that can't be set up: the form then works as before.
     */
    public function formSecret(User $user): ?string
    {
        try {
            $user->createOrGetStripeCustomer();

            return User::stripe()->customerSessions->create([
                'customer' => $user->stripe_id,
                'components' => ['payment_element' => ['enabled' => true, 'features' => [
                    'payment_method_redisplay' => 'enabled',
                    'payment_method_save' => 'enabled',
                    'payment_method_save_usage' => 'on_session',
                    'payment_method_remove' => 'enabled',
                ]]],
            ])->client_secret;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @return array<int, array{id: string, brand: string, last4: string, expires: string, default: bool}> */
    public function list(User $user): array
    {
        if (! Payments::cardEnabled() || ! $user->stripe_id) {
            return [];
        }

        $default = $user->defaultPaymentMethod()?->id;

        return $user->paymentMethods('card')->map(fn (PaymentMethod $pm) => [
            'id' => $pm->id,
            'brand' => self::brand((string) $pm->card->brand),
            'last4' => (string) $pm->card->last4,
            'expires' => sprintf('%02d/%02d', $pm->card->exp_month, $pm->card->exp_year % 100),
            'default' => $pm->id === $default,
        ])->values()->all();
    }

    public function makeDefault(User $user, string $id): void
    {
        $user->updateDefaultPaymentMethod($this->own($user, $id)->asStripePaymentMethod());
    }

    /** The default moves to another card, if there is one. */
    public function remove(User $user, string $id): void
    {
        $card = $this->own($user, $id);
        $wasDefault = $user->defaultPaymentMethod()?->id === $card->id;
        $card->delete();

        if ($wasDefault) {
            $next = $user->paymentMethods('card')->first();
            $next ? $user->updateDefaultPaymentMethod($next->asStripePaymentMethod()) : $user->forceFill(['pm_type' => null, 'pm_last_four' => null])->save();
        }
    }

    /** After a card payment: a card saved for the first time becomes the default. */
    public function rememberFirst(User $user, ?string $paymentMethodId): void
    {
        if (! $paymentMethodId || $user->pm_type) {
            return;
        }

        rescue(function () use ($user, $paymentMethodId) {
            $card = $user->findPaymentMethod($paymentMethodId);

            // Only cards the customer chose to save are attached to them; others throw here.
            if ($card) {
                $user->updateDefaultPaymentMethod($card->asStripePaymentMethod());
            }
        });
    }

    public static function brand(string $brand): string
    {
        return match ($brand) {
            'amex' => 'American Express',
            'diners' => 'Diners Club',
            'unionpay' => 'UnionPay',
            'jcb' => 'JCB',
            default => ucfirst($brand),
        };
    }

    /** The customer's own card, or 404. Cashier refuses cards that belong to someone else. */
    private function own(User $user, string $id): PaymentMethod
    {
        try {
            $card = $user->stripe_id ? $user->findPaymentMethod($id) : null;
        } catch (Throwable) {
            $card = null;
        }

        abort_unless($card !== null, 404);

        return $card;
    }
}
