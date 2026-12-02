<?php

namespace App\Enums;

/** Badges shown on dish cards. */
enum DishTag: string
{
    case Vegetarian = 'veg';
    case Spicy = 'spicy';
    case ChefsPick = 'pick';
    case Bestseller = 'best';
    case Deal = 'deal';

    public function label(): string
    {
        return match ($this) {
            self::Vegetarian => 'Vegetarian',
            self::Spicy => 'Spicy',
            self::ChefsPick => 'Chef’s pick',
            self::Bestseller => 'Bestseller',
            self::Deal => 'Combo deal',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $t) => [$t->value => $t->label()])->all();
    }
}
