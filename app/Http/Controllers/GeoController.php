<?php

namespace App\Http\Controllers;

use App\Geo\Geocoder;
use App\Operations\Operations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Fills in an address form from a pin the customer dropped on the map. */
class GeoController extends Controller
{
    /** Addresses for what's been typed so far, nearest the restaurant first. */
    public function suggest(Request $request, Geocoder $geocoder, Operations $operations): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:120']]);

        return response()->json($geocoder->suggest($data['q'], $operations->pin()));
    }

    public function reverse(Request $request, Geocoder $geocoder): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $found = $geocoder->reverse((float) $data['lat'], (float) $data['lng']);

        return response()->json($found ?? ['line1' => null, 'city' => null, 'postcode' => null]);
    }
}
