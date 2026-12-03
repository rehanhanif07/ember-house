<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;

/** Someone who used "Forgot password?" instead of their invitation has joined too, so the old link must stop working. */
class CloseInvitationOnPasswordReset
{
    public function handle(PasswordReset $event): void
    {
        if ($event->user instanceof User && $event->user->invited_at !== null) {
            $event->user->forceFill(['invited_at' => null, 'email_verified_at' => now()])->save();
        }
    }
}
