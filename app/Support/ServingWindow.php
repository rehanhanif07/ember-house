<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Shared check for "served between HH:MM and HH:MM on these weekdays" rules. */
final class ServingWindow
{
    /**
     * @param  array<int, int>|null  $days  ISO weekdays (1 = Monday … 7 = Sunday); null means every day
     */
    public static function contains(CarbonInterface $at, ?string $from, ?string $until, ?array $days): bool
    {
        if ($days !== null && $days !== [] && ! in_array($at->isoWeekday(), array_map('intval', $days), true)) {
            return false;
        }

        if ($from === null && $until === null) {
            return true;
        }

        $minute = $at->hour * 60 + $at->minute;
        $start = $from !== null ? self::minutes($from) : 0;
        $end = $until !== null ? self::minutes($until) : 24 * 60;

        return $minute >= $start && $minute < $end;
    }

    private static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time) + [1 => 0]);

        return $h * 60 + $m;
    }
}
