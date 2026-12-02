<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Support\Payments;
use RuntimeException;
use Throwable;

/**
 * Cancels an order (by the customer, or rejected by the team) and refunds a paid
 * card payment in full through Stripe. Cash orders have nothing to refund.
 */
class CancelOrder
{
    /** @throws RuntimeException when a card refund can't be made */
    public function handle(Order $order, ?string $reason = null): void
    {
        if ($order->payment_method === PaymentMethod::Card && $order->payment_status === PaymentStatus::Paid) {
            if (! Payments::cardEnabled() || ! $order->stripe_payment_intent) {
                throw new RuntimeException('This card payment can’t be refunded automatically. Refund it in Stripe.');
            }

            try {
                $order->user->refund($order->stripe_payment_intent);
            } catch (Throwable $e) {
                report($e);

                throw new RuntimeException('Stripe couldn’t refund this payment: '.$e->getMessage(), previous: $e);
            }

            $order->payment_status = PaymentStatus::Refunded;
        }

        $order->rejection_reason = $reason;
        $order->moveTo(OrderStatus::Cancelled);
    }
}
