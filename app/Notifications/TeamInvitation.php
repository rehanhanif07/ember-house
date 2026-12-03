<?php

namespace App\Notifications;

use App\Enums\StaffRole;
use App\Team\TeamRoster;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class TeamInvitation extends Notification
{
    /** @param  int|null  $stamp  when they were invited; null when they already have an account */
    public function __construct(public StaffRole $role, public ?int $stamp) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Join the Ember House team')
            ->greeting('Hi '.str($notifiable->name)->before(' ').',')
            ->line("You’ve been added to the Ember House team as {$this->role->label()}.");

        if ($this->stamp === null) {
            return $mail
                ->line('You already have an account with this email address. Sign in with your usual password.')
                ->action('Sign in', url('/admin/login'));
        }

        return $mail
            ->line('Choose a password to finish setting up your account.')
            ->action('Set your password', URL::temporarySignedRoute(
                'team.invite',
                now()->addDays(TeamRoster::INVITE_DAYS),
                ['user' => $notifiable->id, 'stamp' => $this->stamp],
            ))
            ->line('This link works once and expires after '.TeamRoster::INVITE_DAYS.' days. If you weren’t expecting it, you can ignore this email.');
    }
}
