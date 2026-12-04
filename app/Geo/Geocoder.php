<?php

namespace App\Geo;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Turns a street address into map coordinates with OpenStreetMap's Nominatim.
 * Its rules: at most one lookup a second, a User-Agent that names the site, and keep
 * the answers. So every answer is kept for 30 days. A busy second waits for the next
 * one, once; after that the caller falls back to something else.
 */
class Geocoder
{
    /**
     * @param  array{lat: float, lng: float}|null  $near  prefer places around here
     * @return array{lat: float, lng: float}|null null when it can't be found or the service didn't answer
     */
    public function find(string $address, ?array $near = null): ?array
    {
        $address = trim(preg_replace('/\s+/', ' ', $address) ?? '');

        if ($address === '') {
            return null;
        }

        $key = 'geocode:'.sha1(mb_strtolower($address).json_encode($near));
        $kept = Cache::get($key);

        if ($kept !== null) {
            return $kept ?: null;
        }

        $found = $this->ask($address, $near);

        if ($found !== false) {
            // "Not found" is kept for a day, in case it was a typo that gets fixed on the map later.
            Cache::put($key, $found ?? [], $found ? now()->addDays(30) : now()->addDay());
        }

        return $found ?: null;
    }

    /** @return array{lat: float, lng: float}|null|false false when the service didn't answer */
    private function ask(string $address, ?array $near): array|null|false
    {
        $query = ['q' => $address, 'format' => 'jsonv2', 'limit' => 1];

        if ($near) {
            // Prefer, but don't require, results within about 50 km.
            $query += ['viewbox' => implode(',', [$near['lng'] - 0.5, $near['lat'] + 0.5, $near['lng'] + 0.5, $near['lat'] - 0.5]), 'bounded' => 0];
        }

        $answer = false;
        $lookup = function () use ($query, &$answer) {
            try {
                $response = Http::withUserAgent(config('app.name').' delivery check ('.config('app.url').')')
                    ->timeout(4)
                    ->get(rtrim(config('services.nominatim.url'), '/').'/search', $query);

                if ($response->successful()) {
                    $first = $response->json('0');
                    $answer = is_array($first) && isset($first['lat'], $first['lon'])
                        ? ['lat' => (float) $first['lat'], 'lng' => (float) $first['lon']]
                        : null;
                }
            } catch (Throwable $e) {
                report($e);
            }
        };

        if (! RateLimiter::attempt('nominatim', 1, $lookup, 1)) {
            // Someone else's lookup this second: wait for the next one, once.
            Sleep::for(1)->second();

            if (! RateLimiter::attempt('nominatim', 1, $lookup, 1)) {
                return false;
            }
        }

        return $answer;
    }

    /** Straight-line distance in kilometres. */
    public static function km(array $from, array $to): float
    {
        $rad = fn (float $deg) => deg2rad($deg);
        $a = sin($rad($to['lat'] - $from['lat']) / 2) ** 2
            + cos($rad($from['lat'])) * cos($rad($to['lat'])) * sin($rad($to['lng'] - $from['lng']) / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
