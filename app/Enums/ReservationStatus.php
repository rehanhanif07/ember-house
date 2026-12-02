<?php

namespace App\Enums;

enum ReservationStatus: string
{
    /** Group booking waiting for the guest to finish the card hold. */
    case AwaitingCard = 'awaiting_card';
    case Confirmed = 'confirmed';
    case Seated = 'seated';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingCard => 'Awaiting card',
            self::Confirmed => 'Confirmed',
            self::Seated => 'Seated',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::NoShow => 'No-show',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::AwaitingCard => 'warning',
            self::Confirmed => 'info',
            self::Seated => 'success',
            self::Completed => 'gray',
            self::Cancelled => 'gray',
            self::NoShow => 'danger',
        };
    }

    /** Statuses that take up seats. */
    public static function holdingSeats(): array
    {
        return [self::AwaitingCard->value, self::Confirmed->value, self::Seated->value];
    }
}
