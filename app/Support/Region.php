<?php

namespace App\Support;

/**
 * Words and examples that depend on the country (RESTAURANT_COUNTRY): "Postcode" in the UK,
 * "ZIP code" in the US, and example phone numbers and addresses to match.
 */
class Region
{
    public static function uk(): bool
    {
        return strtolower((string) config('ember.country')) === 'gb';
    }

    /** @return array{postcode: string, postcodes: string, city: string, phoneExample: string, streetExample: string, postcodeExample: string, areasExample: string} */
    public static function labels(): array
    {
        return self::uk() ? [
            'postcode' => 'Postcode',
            'postcodes' => 'postcodes',
            'city' => 'Town or city',
            'phoneExample' => '07700 900123',
            'streetExample' => '12 High Street',
            'postcodeExample' => 'SE1 7PB',
            'areasExample' => 'SE1, SE11, SW8',
        ] : [
            'postcode' => 'ZIP code',
            'postcodes' => 'ZIP codes',
            'city' => 'City',
            'phoneExample' => '(555) 010-2030',
            'streetExample' => '245 Market Street',
            'postcodeExample' => '62701',
            'areasExample' => '62701, 62702, 62703',
        ];
    }
}
