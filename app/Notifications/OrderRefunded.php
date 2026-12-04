<?php

namespace App\Notifications;

use App\Enums\PaymentMethod;
use App\Models\OrderRefund;
use App\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderRefunded extends Notification
{
    public function __construct(public OrderRefund $refund) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->refund->order;
        $amount = Money::format((float) $this->refund->amount);

        return (new MailMessage)
            ->subject("Your refund for order {$order->number}")
            ->greeting('Hi '.str($order->contact_name)->before(' ').',')
            ->line("We’ve refunded {$amount} for order {$order->number}.")
            ->line('For: '.$this->refund->summary())
            ->line($this->refund->method === PaymentMethod::Card
                ? 'It goes back to the card you paid with and usually appears within 5 to 10 business days, depending on your bank.'
                : 'You paid in cash, so our team gives it back to you directly. If you haven’t received it, call us at '.config('ember.phone').'.')
            ->action('View your order', route('orders.show', $order))
            ->line('We’re sorry something wasn’t right, and we hope to see you again soon.');
    }
}
