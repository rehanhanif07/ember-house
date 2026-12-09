<?php

namespace App\Geo;

use App\Operations\Operations;

/** What a page needs to draw a map: where to centre it and the map pictures. Null until the restaurant's pin is set. */
class MapSettings
{
    /** @return array{lat: float, lng: float, tiles: string, credit: string, pinRequired: bool, suggest: bool}|null */
    public static function forPage(Operations $operations): ?array
    {
        $pin = $operations->pin();

        return $pin ? [...$pin, 'tiles' => config('services.map_tiles.url'), 'credit' => config('services.map_tiles.credit'), 'pinRequired' => $operations->pinRequired(), 'suggest' => Geocoder::suggests()] : null;
    }
}
