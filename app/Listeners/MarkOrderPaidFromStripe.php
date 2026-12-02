<?php

namespace App\Listeners;

use App\Models\Order;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * Backup for the return page: if the customer closes the tab after paying,
 * Stripe's webhook still marks the order as paid.
 */
class MarkOrderPaidFromStripe
{
    public function handle(WebhookReceived $event): void
    {
        if (($event->payload['type'] ?? null) !== 'payment_intent.succeeded') {
            return;
        }

        $intent = $event->payload['data']['object']['id'] ?? null;

        if ($intent) {
            Order::query()->where('stripe_payment_intent', $intent)->first()?->markPaid();
        }
    }
}
