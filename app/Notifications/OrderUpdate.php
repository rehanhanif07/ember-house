<?php

namespace App\Notifications;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;

/** The moments a customer wants to hear about: on its way, ready to collect, or cancelled. */
class OrderUpdate extends Notification
{
    public function __construct(public Order $order, public OrderStatus $status) {}

    /**
     * Called when an order's status changes. Sent after the response, so a slow mail server
     * doesn't hold up the orders board, and once per step even if two tablets press together.
     */
    public static function announce(Order $order, OrderStatus $before): void
    {
        $status = $order->status;
        $worthTelling = match ($status) {
            OrderStatus::OutForDelivery => true,
            OrderStatus::Ready => $order->fulfilment === Fulfilment::Pickup,
            // A card order nobody paid for was never really placed.
            OrderStatus::Cancelled => $before !== OrderStatus::AwaitingPayment,
            default => false,
        };

        if (! $worthTelling) {
            return;
        }

        $id = $order->id;

        defer(fn () => rescue(function () use ($id, $status) {
            $order = Order::query()->with('user')->find($id);

            if ($order?->user->email && Cache::add("order-update:{$id}:{$status->value}", true, now()->addDay())) {
                $order->user->notify(new self($order, $status));
            }
        }), "order-update-{$id}-{$status->value}", always: true);
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting('Hi '.str($this->order->contact_name)->before(' ').',');

        match ($this->status) {
            OrderStatus::OutForDelivery => $this->onItsWay($mail),
            OrderStatus::Ready => $this->readyToCollect($mail),
            default => $this->cancelled($mail),
        };

        return $mail;
    }

    private function onItsWay(MailMessage $mail): void
    {
        $order = $this->order;
        $rider = $order->rider ? str($order->rider->name)->before(' ')->value() : 'Your rider';
        $address = collect($order->address)->only(['line1', 'line2', 'city'])->filter()->join(', ');

        $mail->subject("Your order {$order->number} is on its way")
            ->line("{$rider} has picked up your food and is heading to {$address}. It usually takes about ".config('ember.delivery.ride_minutes').' minutes.');

        if ($order->payment_status->value === 'unpaid') {
            $mail->line('Please have '.Money::format((float) $order->total).' ready in cash.');
        }

        $mail->action('Track your order', route('orders.show', $order));
    }

    private function readyToCollect(MailMessage $mail): void
    {
        $order = $this->order;

        $mail->subject("Your order {$order->number} is ready to collect")
            ->line('Your food is hot and waiting at Ember House, '.config('ember.address').'.')
            ->line("Give your order number, {$order->number}, at the counter.");

        if ($order->payment_status->value === 'unpaid') {
            $mail->line('To pay when you collect: '.Money::format((float) $order->total).'.');
        }

        $mail->action('View your order', route('orders.show', $order));
    }

    private function cancelled(MailMessage $mail): void
    {
        $order = $this->order;
        $byCustomer = $order->rejection_reason === Order::CANCELLED_BY_CUSTOMER;
        $refunded = (float) $order->refunds()->where('status', OrderRefund::DONE)->sum('amount');

        $mail->subject("Your order {$order->number} is cancelled")
            ->line($byCustomer
                ? "We’ve cancelled order {$order->number}, as you asked."
                : "We’re sorry, we had to cancel order {$order->number}.");

        // "Cancelled by the team" tells a customer nothing.
        if (! $byCustomer && $order->rejection_reason && $order->rejection_reason !== Order::CANCELLED_BY_TEAM) {
            $mail->line('Reason: '.lcfirst($order->rejection_reason).'.');
        }

        $mail->line($refunded > 0
            ? 'We’ve refunded '.Money::format($refunded).' to your card. It usually appears within 5 to 10 business days, depending on your bank.'
            : 'You haven’t been charged.');

        if ($order->reward_points > 0) {
            $mail->line("The {$order->reward_points} points you used are back in your account.");
        }

        $mail->action('Browse the menu', route('menu'))
            ->line('Questions? Call us at '.config('ember.phone').'.');
    }
}
