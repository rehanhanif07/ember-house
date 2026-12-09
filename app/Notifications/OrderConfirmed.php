<?php

namespace App\Notifications;

use App\Operations\Operations;
use App\Http\Controllers\OrderController;
use App\Enums\Fulfilment;
use App\Enums\PaymentStatus;
use App\Models\OnlineOrdering;
use App\Models\Order;
use App\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The receipt. Sent once, through Order::sendConfirmation(). */
class OrderConfirmed extends Notification
{
    public function __construct(public Order $order) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order->loadMissing('items');
        $delivery = $order->fulfilment === Fulfilment::Delivery;
        $amount = fn (mixed $value) => Money::format($value);
        // The estimate they saw when ordering, busy time included.
        $eta = (new OnlineOrdering(['extra_minutes' => $order->extra_minutes]))->quoted(config($delivery ? 'ember.delivery.eta' : 'ember.pickup.eta'));

        $totals = array_filter([
            'Subtotal' => $amount($order->subtotal),
            'Promo '.$order->promo_code => (float) $order->discount > 0 ? '−'.$amount($order->discount) : null,
            $order->reward_name ?? 'Reward' => (float) $order->reward_value > 0 ? '−'.$amount($order->reward_value) : null,
            'Delivery' => $delivery ? ((float) $order->delivery_fee > 0 ? $amount($order->delivery_fee) : 'Free') : null,
            'Service fee' => $amount($order->service_fee),
            // Added tax is part of the sum. Included tax (UK VAT) is noted under the total instead.
            OrderController::taxLabel($order) => $order->tax_included ? null : $amount($order->tax),
            'Rider tip' => (float) $order->tip > 0 ? $amount($order->tip) : null,
        ]);

        return (new MailMessage)
            ->subject("Your Ember House order {$order->number}")
            ->view(['mail.order-confirmed', 'mail.order-confirmed-text'], [
                'order' => $order,
                'firstName' => str($order->contact_name)->before(' ')->value(),
                'whenLabel' => $delivery ? 'Delivery' : 'Pickup',
                'when' => $order->scheduled_for
                    ? $order->scheduled_for->setTimezone(config('ember.timezone'))->format('l, F j \a\t g:i a')
                    : "As soon as possible, about {$eta}",
                'whereLabel' => $delivery ? 'Delivering to' : 'Pick up from',
                'where' => $delivery ? collect($order->address)->filter()->join(', ') : 'Ember House, '.config('ember.address'),
                'payment' => $order->payment_status === PaymentStatus::Paid ? 'Paid by card' : $order->payment_method->label($order->fulfilment),
                'totals' => $totals,
                'total' => $amount($order->total),
                'taxNote' => $order->tax_included && (float) $order->tax > 0 ? 'Includes '.$amount($order->tax).' '.app(Operations::class)->taxName() : null,
                'amount' => $amount,
                'url' => route('orders.show', $order),
                'phone' => config('ember.phone'),
            ]);
    }
}
