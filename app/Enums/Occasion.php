<?php

namespace App\Enums;

enum Occasion: string
{
    case Birthday = 'birthday';
    case Anniversary = 'anniversary';
    case DateNight = 'date';
    case Business = 'business';

    public function label(): string
    {
        return match ($this) {
            self::Birthday => 'Birthday',
            self::Anniversary => 'Anniversary',
            self::DateNight => 'Date night',
            self::Business => 'Business',
        };
    }
}
