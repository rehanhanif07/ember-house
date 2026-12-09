<?php

namespace App\Site;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;

/**
 * The restaurant's address, phone, email, social links and Contact page notes, as set in
 * Admin → Restaurant details. Saved values replace config('ember.*') when the app starts,
 * so every page, email, receipt and the rider page use them. Until someone saves, the
 * .env values (RESTAURANT_ADDRESS and friends) are used.
 */
class RestaurantDetails
{
    private const KEY = 'restaurant';

    private const CACHE = 'site-settings:restaurant';

    /** The config keys this page owns. */
    public const FIELDS = ['address', 'city_line', 'phone', 'email', 'founded', 'social', 'getting_here'];

    /** Puts the saved details into config. Called once per request. */
    public static function apply(): void
    {
        $saved = Cache::rememberForever(self::CACHE, function () {
            $data = SiteSetting::query()->where('key', self::KEY)->value('data');

            return is_array($data) ? $data : (json_decode((string) $data, true) ?? []);
        });

        foreach (array_intersect_key($saved, array_flip(self::FIELDS)) as $key => $value) {
            config(["ember.{$key}" => $value]);
        }
    }

    /** @return array<string, mixed> what the site uses now */
    public static function current(): array
    {
        return collect(self::FIELDS)->mapWithKeys(fn (string $key) => [$key => config("ember.{$key}")])->all();
    }

    /** @param  array<string, mixed>  $data */
    public static function save(array $data): void
    {
        SiteSetting::query()->updateOrCreate(['key' => self::KEY], ['data' => array_intersect_key($data, array_flip(self::FIELDS))]);
        Cache::forget(self::CACHE);
        self::apply();
    }
}
