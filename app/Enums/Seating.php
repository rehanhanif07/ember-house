<?php

namespace App\Enums;

enum Seating: string
{
    case DiningRoom = 'dining_room';
    case Patio = 'patio';
    case ChefsCounter = 'counter';
    case Any = 'any';

    public function label(): string
    {
        return match ($this) {
            self::DiningRoom => 'Dining room',
            self::Patio => 'Patio',
            self::ChefsCounter => 'Chef’s counter',
            self::Any => 'No preference',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::DiningRoom => 'Warm and lively',
            self::Patio => 'Heated, seasonal',
            self::ChefsCounter => 'Watch the grill',
            self::Any => 'First available',
        };
    }
}
