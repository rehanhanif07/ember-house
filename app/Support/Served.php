<?php

namespace App\Support;

/**
 * The "Served" choices in Menu: when a dish or a whole category can be ordered.
 * They fill the same from / until / days fields; anything else set earlier shows as "Custom".
 */
final class Served
{
    /** @var array<string, array{label: string, from: string|null, until: string|null, days: array<int, int>|null, menu: string|null}> */
    public const PRESETS = [
        'all' => ['label' => 'All day', 'from' => null, 'until' => null, 'days' => null, 'menu' => null],
        'lunch' => ['label' => 'Lunch only (12–4 pm)', 'from' => '12:00', 'until' => '16:00', 'days' => null, 'menu' => 'Lunch only · 12–4 pm'],
        'dinner' => ['label' => 'Dinner only (from 5 pm)', 'from' => '17:00', 'until' => null, 'days' => null, 'menu' => 'Dinner only · from 5 pm'],
        'weekday_lunch' => ['label' => 'Weekdays 12–4 pm', 'from' => '12:00', 'until' => '16:00', 'days' => [1, 2, 3, 4, 5], 'menu' => 'Weekdays · 12–4 pm'],
    ];

    /** @param  array<int, int|string>|null  $days */
    public static function key(?string $from, ?string $until, ?array $days): string
    {
        $days = $days ? array_values(array_map('intval', $days)) : null;

        if ($days) {
            sort($days);
        }

        foreach (self::PRESETS as $key => $p) {
            if (self::time($from) === $p['from'] && self::time($until) === $p['until'] && ($days ?: null) === $p['days']) {
                return $key;
            }
        }

        return 'custom';
    }

    /** "All day", or a description of hours set some other way. */
    public static function label(?string $from, ?string $until, ?array $days): string
    {
        $key = self::key($from, $until, $days);

        if ($key !== 'custom') {
            return str(self::PRESETS[$key]['label'])->before(' (')->value();
        }

        $time = fn (?string $t) => $t ? str(date('g:i a', strtotime($t)))->replace(':00', '')->value() : null;
        $hours = match (true) {
            $from && $until => $time($from).'–'.$time($until),
            (bool) $from => 'from '.$time($from),
            (bool) $until => 'until '.$time($until),
            default => 'all day',
        };
        $names = [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

        return ucfirst(($days ? collect($days)->map(fn ($d) => $names[(int) $d] ?? '')->join(', ').' ' : '').$hours);
    }

    /**
     * The fields to save for a choice.
     *
     * @return array{available_from: string|null, available_until: string|null, available_days: array<int, int>|null}
     */
    public static function fields(string $key): array
    {
        $p = self::PRESETS[$key];

        return ['available_from' => $p['from'], 'available_until' => $p['until'], 'available_days' => $p['days']];
    }

    private static function time(?string $time): ?string
    {
        return $time ? substr($time, 0, 5) : null;
    }
}
