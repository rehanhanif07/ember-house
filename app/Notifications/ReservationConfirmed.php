<?php

namespace App\Notifications;

use App\Models\Reservation;
use App\Reservations\BookingRules;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReservationConfirmed extends Notification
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
        $when = $r->localStart()->format('l, F j \a\t g:i a');
        $guests = $r->party_size.' '.str('guest')->plural($r->party_size);
        $hours = app(BookingRules::class)->get('free_cancel_hours');

        $mail = (new MailMessage)
            ->subject("Your table is booked: {$when}")
            ->greeting('See you soon, '.str($r->contact_name)->before(' ').'!')
            ->line("Your table for {$guests} is confirmed for {$when}.")
            ->line('Booking reference: '.$r->reference)
            ->line('Ember House, '.config('ember.address'));

        if ($r->hasCardHold()) {
            $mail->line("We’re holding your {$r->card_label}. Nothing has been charged. A no-show fee of $".number_format($r->noShowFeeTotal(), 2)
                .' applies only if nobody arrives within '.app(BookingRules::class)->get('hold_table_minutes')." minutes and the booking wasn’t cancelled at least {$hours} hours before.");
        }

        return $mail
            ->action('View or cancel your booking', route('reservations.show', $r))
            ->line("Plans changed? Please cancel at least {$hours} hours ahead so we can offer the table to someone else.");
    }
}
