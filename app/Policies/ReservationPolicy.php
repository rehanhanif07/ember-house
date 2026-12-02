<?php

namespace App\Policies;

use App\Enums\Ability;
use App\Models\Reservation;
use App\Models\User;

class ReservationPolicy
{
    /** Guests see their own bookings; the floor team sees all of them. */
    public function view(User $user, Reservation $reservation): bool
    {
        return $reservation->user_id === $user->id || $this->viewAny($user);
    }

    public function viewAny(User $user): bool
    {
        return $user->can(Ability::ReservationsManage->value) || $user->can(Ability::ReservationsCheckIn->value);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Reservation $reservation): bool
    {
        return $user->can(Ability::ReservationsManage->value);
    }

    public function checkIn(User $user, Reservation $reservation): bool
    {
        return $user->can(Ability::ReservationsCheckIn->value);
    }

    public function chargeNoShow(User $user, Reservation $reservation): bool
    {
        return $user->can(Ability::NoShowFeesCharge->value);
    }

    public function delete(User $user, Reservation $reservation): bool
    {
        return false;
    }
}
