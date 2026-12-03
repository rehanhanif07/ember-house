<?php

namespace App\Refunds;

use App\Models\OrderRefund;
use App\Models\User;
use Stripe\Refund;

/** The only place that asks Stripe to send money back. */
class StripeRefunds
{
    /** Safe to repeat: the key makes Stripe return the first refund instead of making another. */
    public function create(OrderRefund $refund): Refund
    {
        return User::stripe()->refunds->create([
            'payment_intent' => $refund->order->stripe_payment_intent,
            'amount' => (int) round((float) $refund->amount * 100),
            'metadata' => ['order' => $refund->order->number, 'order_refund' => (string) $refund->id],
        ], ['idempotency_key' => "ember-order-refund-{$refund->id}"]);
    }

    /** Stripe forgets keys after a day, so a later retry looks for the refund first. */
    public function find(OrderRefund $refund): ?Refund
    {
        $refunds = User::stripe()->refunds->all(['payment_intent' => $refund->order->stripe_payment_intent, 'limit' => 100]);

        foreach ($refunds->data as $made) {
            if (($made->metadata['order_refund'] ?? null) === (string) $refund->id) {
                return $made;
            }
        }

        return null;
    }
}
