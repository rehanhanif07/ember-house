<?php

namespace App\Enums;

enum DishStatus: string
{
    case Available = 'available';
    case SoldOut = 'sold_out';
    case Hidden = 'hidden';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'On menu',
            self::SoldOut => 'Sold out today',
            self::Hidden => 'Hidden',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::SoldOut => 'danger',
            self::Hidden => 'gray',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
