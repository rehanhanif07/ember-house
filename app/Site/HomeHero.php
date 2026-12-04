<?php

namespace App\Site;

use App\Models\SiteSetting;
use App\Operations\Operations;
use App\Support\Money;
use Illuminate\Support\Facades\Storage;

/**
 * The top of the home page: the badge, headline, intro, picture and three numbers, as set in
 * Admin → Home page. config('ember.home_hero') has the values used until someone saves.
 */
class HomeHero
{
    private const KEY = 'home_hero';

    /** @return array<string, mixed> */
    public function all(): array
    {
        $saved = SiteSetting::query()->where('key', self::KEY)->value('data');

        return [...config('ember.home_hero'), ...(is_array($saved) ? $saved : json_decode((string) $saved, true) ?? [])];
    }

    /** @param  array<string, mixed>  $data */
    public function save(array $data): void
    {
        SiteSetting::query()->updateOrCreate(['key' => self::KEY], ['data' => $data]);
    }

    /**
     * What the home page shows. The headline is split around the highlighted words,
     * which show in orange italics.
     *
     * @return array<string, mixed>
     */
    public function forPage(?string $dishImage, ?string $dishName): array
    {
        $h = $this->all();
        $custom = $h['image_mode'] === 'custom' && $h['image_path'];
        $headline = (string) $h['headline'];
        $highlight = trim((string) $h['highlight']);
        $at = $highlight !== '' ? mb_stripos($headline, $highlight) : false;

        return [
            'badge' => $h['badge'],
            'headline' => $at === false
                ? [$headline, '', '']
                : [mb_substr($headline, 0, $at), mb_substr($headline, $at, mb_strlen($highlight)), mb_substr($headline, $at + mb_strlen($highlight))],
            'intro' => $h['intro'],
            'image' => $custom ? Storage::disk('public')->url($h['image_path']) : $dishImage,
            'imageAlt' => $custom ? $h['image_alt'] : (string) $dishName,
            // The round photo in the yellow strip is always a dish.
            'bannerImage' => $dishImage,
            'bannerTitle' => $h['banner_title'],
            'bannerText' => str_replace('{free}', Money::format((float) app(Operations::class)->get('free_over')), (string) $h['banner_text']),
            'showFrom' => (bool) $h['show_from'],
            'stats' => collect($h['stats'])->filter(fn (array $s) => trim($s['value'] ?? '') !== '' || trim($s['label'] ?? '') !== '')->values()->all(),
        ];
    }
}
