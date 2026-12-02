<?php

namespace App\Reservations;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Carbon\CarbonImmutable;

/**
 * Which table times can still be booked. Each booking keeps its seats for a sitting
 * (90 minutes by default); a time is full when the guests already sitting then plus
 * the new party would go over the restaurant's seats. All times are restaurant time.
 */
class TableAvailability
{
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('ember.timezone'));
    }

    /** @return array<int, string> dates (Y-m-d) guests can book */
    public function bookableDates(): array
    {
        $today = self::now()->startOfDay();

        return collect(range(0, (int) config('ember.reservations.book_days_ahead') - 1))
            ->map(fn (int $i) => $today->addDays($i)->toDateString())
            ->all();
    }

    /**
     * Every time on a day, grouped into sittings, with whether it can take this party.
     *
     * @return array<int, array{label: string, slots: array<int, array{minutes: int, available: bool, reason: string|null}>}>
     */
    public function day(string $date, int $partySize, ?int $ignoreReservationId = null): array
    {
        $day = CarbonImmutable::createFromFormat('Y-m-d', $date, config('ember.timezone'))->startOfDay();
        $config = config('ember.reservations');
        $earliest = self::now()->addMinutes((int) $config['lead_minutes']);
        $seated = $this->seatedGuests($day, $ignoreReservationId);

        return collect($config['sittings'])->map(function (array $sitting) use ($day, $config, $earliest, $seated, $partySize) {
            $slots = [];

            for ($m = self::minutes($sitting['from']); $m <= self::minutes($sitting['until']); $m += (int) $config['slot_minutes']) {
                $at = $day->addMinutes($m);
                $reason = null;

                if ($at->lt($earliest)) {
                    $reason = 'past';
                } elseif ($this->peakGuests($seated, $m, (int) $config['sitting_minutes']) + $partySize > (int) $config['seats']) {
                    $reason = 'full';
                }

                $slots[] = ['minutes' => $m, 'available' => $reason === null, 'reason' => $reason];
            }

            return ['label' => $sitting['label'], 'slots' => $slots];
        })->all();
    }

    /** Why this booking time can't be used, or null when it can. */
    public function problem(string $date, int $minutes, int $partySize, ?int $ignoreReservationId = null): ?string
    {
        if (! in_array($date, $this->bookableDates(), true)) {
            return 'Please pick one of the dates shown.';
        }

        $slot = collect($this->day($date, $partySize, $ignoreReservationId))
            ->flatMap(fn (array $sitting) => $sitting['slots'])
            ->firstWhere('minutes', $minutes);

        return match (true) {
            $slot === null => 'Please pick one of the times shown.',
            $slot['reason'] === 'past' => 'That time has passed. Please pick a later one.',
            $slot['reason'] === 'full' => 'Sorry, that time just filled up. Please pick another.',
            default => null,
        };
    }

    /**
     * Guests per start minute on this day.
     *
     * @return array<int, int>
     */
    private function seatedGuests(CarbonImmutable $day, ?int $ignoreReservationId): array
    {
        return Reservation::query()
            ->whereIn('status', ReservationStatus::holdingSeats())
            // A group that never finished the card hold stops blocking the table after 30 minutes.
            ->where(fn ($q) => $q->where('status', '!=', ReservationStatus::AwaitingCard->value)->orWhere('created_at', '>', now()->subMinutes(30)))
            ->whereBetween('starts_at', [$day->utc(), $day->addDay()->utc()])
            ->when($ignoreReservationId, fn ($q) => $q->whereKeyNot($ignoreReservationId))
            ->get(['starts_at', 'party_size'])
            ->groupBy(fn (Reservation $r) => $r->localStart()->hour * 60 + $r->localStart()->minute)
            ->map(fn ($group) => (int) $group->sum('party_size'))
            ->all();
    }

    /** Most guests at the table at any moment of a new sitting starting at $start. */
    private function peakGuests(array $seated, int $start, int $length): int
    {
        $peak = 0;

        foreach (range($start, $start + $length - 1, 15) as $moment) {
            $here = 0;

            foreach ($seated as $begins => $guests) {
                if ($begins <= $moment && $moment < $begins + $length) {
                    $here += $guests;
                }
            }

            $peak = max($peak, $here);
        }

        return $peak;
    }

    public static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time) + [1 => 0]);

        return $h * 60 + $m;
    }
}
