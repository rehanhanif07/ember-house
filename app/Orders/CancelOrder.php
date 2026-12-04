<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Refunds\RefundOrder;
use RuntimeException;

/**
 * Cancels an order (by the customer, or rejected by the team) and refunds whatever
 * is left of a card payment through Stripe. Cash orders have nothing to refund.
 */
class CancelOrder
{
    public function __construct(private RefundOrder $refunds) {}

    /** @throws RuntimeException when a card refund can't be made */
    public function handle(Order $order, ?string $reason = null): void
    {
        if ($order->payment_method === PaymentMethod::Card) {
            // The cancellation email mentions the refund.
            $this->refunds->rest($order, $reason ?? 'Order cancelled', auth()->user(), email: false);
            $order->refresh();
        }

        $order->rejection_reason = $reason;
        $order->moveTo(OrderStatus::Cancelled);
    }
}
