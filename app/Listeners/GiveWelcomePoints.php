<?php

namespace App\Listeners;

use App\Loyalty\EmberClub;
use App\Models\User;
use Illuminate\Auth\Events\Verified;

class GiveWelcomePoints
{
    public function __construct(private EmberClub $club) {}

    public function handle(Verified $event): void
    {
        if ($event->user instanceof User) {
            $this->club->welcome($event->user);
        }
    }
}
