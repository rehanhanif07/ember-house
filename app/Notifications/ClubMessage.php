<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A short Ember Club email: points about to expire, or a birthday treat. */
class ClubMessage extends Notification
{
    /** @param  array<int, string>  $lines */
    public function __construct(public string $subject, public array $lines) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject)
            ->greeting('Hi '.str($notifiable->name)->before(' ').',')
            ->lines($this->lines)
            ->action('Browse the menu', route('menu'));
    }
}
