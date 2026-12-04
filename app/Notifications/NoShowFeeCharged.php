<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NoShowFeeCharged extends Notification
{
    public function __construct(public Reservation $reservation) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->reservation;
        $fee = Money::format($r->noShowFeeTotal());

        return (new MailMessage)
            ->subject("No-show fee for booking {$r->reference}")
            ->greeting('Hi '.str($r->contact_name)->before(' ').',')
            ->line("We missed you on {$r->localStart()->format('l, F j \a\t g:i a')}. We kept your table for {$r->party_size} guests, so we’ve charged the no-show fee you agreed to when booking: {$fee} to {$r->card_label}.")
            ->line('If you think this is a mistake, call us at '.config('ember.phone').' and we’ll look into it.');
    }
}
