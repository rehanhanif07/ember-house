<?php

namespace App\Geo;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Addresses ↔ map coordinates. Geoapify when GEOAPIFY_KEY is set (it also suggests
 * addresses as people type); otherwise OpenStreetMap's Nominatim, which allows one
 * lookup a second and no suggestions. Every answer is kept for 30 days, so the same
 * address or pin is never asked about twice. Searches stay in RESTAURANT_COUNTRY.
 */
class Geocoder
{
    private const GEOAPIFY = 'https://api.geoapify.com/v1/geocode';

    /** Suggestions as people type need Geoapify: Nominatim's rules don't allow them. */
    public static function suggests(): bool
    {
        return filled(config('services.geoapify.key'));
    }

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

        return $this->remember('geocode:en:'.sha1(mb_strtolower($address).json_encode($near)), fn () => self::suggests()
            ? $this->geoapify('search', ['text' => $address, 'limit' => 1, ...$this->area($near)], fn (array $r) => isset($r[0]['lat']) ? ['lat' => (float) $r[0]['lat'], 'lng' => (float) $r[0]['lon']] : null)
            : $this->nominatim('/search', ['q' => $address, 'format' => 'jsonv2', 'limit' => 1, ...$this->viewbox($near)], function (Response $response) {
                $first = $response->json('0');

                return is_array($first) && isset($first['lat'], $first['lon']) ? ['lat' => (float) $first['lat'], 'lng' => (float) $first['lon']] : null;
            }));
    }

    /**
     * The street, city and postcode at a pin, for the customer to check. Kept by the pin
     * rounded to about a metre.
     *
     * @return array{line1: string|null, city: string|null, postcode: string|null}|null
     */
    public function reverse(float $lat, float $lng): ?array
    {
        return $this->remember('geocode-reverse:en:'.round($lat, 5).','.round($lng, 5), fn () => self::suggests()
            ? $this->geoapify('reverse', ['lat' => $lat, 'lon' => $lng], fn (array $r) => isset($r[0]) ? self::fromGeoapify($r[0]) : null)
            : $this->nominatim('/reverse', ['lat' => $lat, 'lon' => $lng, 'format' => 'jsonv2', 'zoom' => 18, 'addressdetails' => 1], function (Response $response) {
                $a = $response->json('address');

                return is_array($a) ? [
                    'line1' => trim(($a['house_number'] ?? '').' '.($a['road'] ?? $a['pedestrian'] ?? $a['neighbourhood'] ?? '')) ?: null,
                    'city' => $a['city'] ?? $a['town'] ?? $a['village'] ?? $a['suburb'] ?? $a['county'] ?? null,
                    'postcode' => $a['postcode'] ?? null,
                ] : null;
            }));
    }

    /**
     * Up to 5 addresses for what's been typed so far, nearest the restaurant first.
     * Empty without Geoapify, or for fewer than 3 letters.
     *
     * @param  array{lat: float, lng: float}|null  $near
     * @return array<int, array{label: string, line1: string|null, city: string|null, postcode: string|null, lat: float, lng: float}>
     */
    public function suggest(string $text, ?array $near = null): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');

        if (! self::suggests() || mb_strlen($text) < 3) {
            return [];
        }

        return $this->remember('geocode-suggest:en:'.sha1(mb_strtolower($text).json_encode($near)), fn () => $this->geoapify(
            'autocomplete',
            ['text' => $text, 'limit' => 5, ...$this->area($near)],
            fn (array $results) => collect($results)
                ->filter(fn (array $r) => isset($r['lat'], $r['lon']))
                ->map(fn (array $r) => [
                    'label' => (string) ($r['formatted'] ?? trim(($r['address_line1'] ?? '').', '.($r['address_line2'] ?? ''), ', ')),
                    ...self::fromGeoapify($r),
                    'lat' => (float) $r['lat'],
                    'lng' => (float) $r['lon'],
                ])
                ->values()
                ->all(),
        ), days: 7) ?? [];
    }

    /** Straight-line distance in kilometres. */
    public static function km(array $from, array $to): float
    {
        $rad = fn (float $deg) => deg2rad($deg);
        $a = sin($rad($to['lat'] - $from['lat']) / 2) ** 2
            + cos($rad($from['lat'])) * cos($rad($to['lat'])) * sin($rad($to['lng'] - $from['lng']) / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * An answer kept for later. "Not found" is kept for a day, in case of a typo; no answer
     * at all (the service was down) isn't kept.
     *
     * @param  callable(): (array|null|false)  $ask
     */
    private function remember(string $key, callable $ask, int $days = 30): mixed
    {
        $kept = Cache::get($key);

        if ($kept !== null) {
            return $kept ?: null;
        }

        $found = $ask();

        if ($found !== false) {
            Cache::put($key, $found ?: [], $found ? now()->addDays($days) : now()->addDay());
        }

        return $found ?: null;
    }

    /**
     * @param  callable(array<int, array<string, mixed>>): mixed  $read  gets the results list
     * @return mixed false when Geoapify didn't answer
     */
    private function geoapify(string $endpoint, array $query, callable $read): mixed
    {
        try {
            $response = Http::timeout(4)->get(self::GEOAPIFY.'/'.$endpoint, [...$query, 'format' => 'json', 'lang' => 'en', 'apiKey' => config('services.geoapify.key')]);

            return $response->successful() ? $read((array) $response->json('results', [])) : false;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Nominatim allows one lookup a second, and asks to be named. A busy second waits for
     * the next one, once.
     *
     * @param  callable(Response): mixed  $read
     * @return mixed false when it didn't answer
     */
    private function nominatim(string $path, array $query, callable $read): mixed
    {
        if ($country = config('ember.country')) {
            $query['countrycodes'] = strtolower($country);
        }

        // English names, not the local script.
        $query['accept-language'] = 'en';

        $answer = false;
        $lookup = function () use ($path, $query, $read, &$answer) {
            try {
                $response = Http::withUserAgent(config('app.name').' address check ('.config('app.url').')')
                    ->timeout(4)
                    ->get(rtrim(config('services.nominatim.url'), '/').$path, $query);

                if ($response->successful()) {
                    $answer = $read($response);
                }
            } catch (Throwable $e) {
                report($e);
            }
        };

        if (! RateLimiter::attempt('nominatim', 1, $lookup, 1)) {
            Sleep::for(1)->second();

            if (! RateLimiter::attempt('nominatim', 1, $lookup, 1)) {
                return false;
            }
        }

        return $answer;
    }

    /** Geoapify: only this country, nearest the restaurant first. */
    private function area(?array $near): array
    {
        return array_filter([
            'filter' => ($country = config('ember.country')) ? 'countrycode:'.strtolower($country) : null,
            'bias' => $near ? "proximity:{$near['lng']},{$near['lat']}" : null,
        ]);
    }

    /** Nominatim: prefer, but don't require, results within about 50 km. */
    private function viewbox(?array $near): array
    {
        return $near ? ['viewbox' => implode(',', [$near['lng'] - 0.5, $near['lat'] + 0.5, $near['lng'] + 0.5, $near['lat'] - 0.5]), 'bounded' => 0] : [];
    }

    /** @return array{line1: string|null, city: string|null, postcode: string|null} */
    private static function fromGeoapify(array $r): array
    {
        $street = trim(($r['housenumber'] ?? '').' '.($r['street'] ?? ''));

        return [
            'line1' => $street !== '' ? $street : ($r['address_line1'] ?? $r['name'] ?? null),
            'city' => $r['city'] ?? $r['town'] ?? $r['village'] ?? $r['suburb'] ?? $r['county'] ?? null,
            'postcode' => $r['postcode'] ?? null,
        ];
    }
}
