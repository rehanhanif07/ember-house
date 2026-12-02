<?php

namespace App\Enums;

/** The 14 major food allergens (as listed on the allergen guide). */
enum Allergen: string
{
    case Gluten = 'gluten';
    case Crustaceans = 'crustaceans';
    case Eggs = 'eggs';
    case Fish = 'fish';
    case Peanuts = 'peanuts';
    case Soy = 'soy';
    case Milk = 'milk';
    case TreeNuts = 'tree_nuts';
    case Celery = 'celery';
    case Mustard = 'mustard';
    case Sesame = 'sesame';
    case Sulphites = 'sulphites';
    case Lupin = 'lupin';
    case Molluscs = 'molluscs';

    public function label(): string
    {
        return match ($this) {
            self::Gluten => 'Gluten',
            self::Crustaceans => 'Crustaceans',
            self::Eggs => 'Eggs',
            self::Fish => 'Fish',
            self::Peanuts => 'Peanuts',
            self::Soy => 'Soy',
            self::Milk => 'Milk',
            self::TreeNuts => 'Tree nuts',
            self::Celery => 'Celery',
            self::Mustard => 'Mustard',
            self::Sesame => 'Sesame',
            self::Sulphites => 'Sulphites',
            self::Lupin => 'Lupin',
            self::Molluscs => 'Molluscs',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $a) => [$a->value => $a->label()])->all();
    }
}
