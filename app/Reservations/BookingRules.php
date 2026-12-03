<?php

namespace App\Reservations;

use App\Models\ReservationSettings;
use Carbon\CarbonImmutable;

/**
 * The table booking rules, as set in Admin → Reservations. config('ember.reservations')
 * has the values used until someone saves that page. One instance per request.
 */
class BookingRules
{
    /** @var array<string, mixed>|null */
    private ?array $data = null;

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->data ??= [...config('ember.reservations'), ...(ReservationSettings::query()->oldest('id')->first()?->data ?? [])];
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key];
    }

    /** @param  array<string, mixed>  $changes */
    public function save(array $changes): void
    {
        $row = ReservationSettings::query()->oldest('id')->first() ?? new ReservationSettings;
        $row->fill(['data' => [...($row->data ?? []), ...$changes]])->save();
        $this->data = null;
    }

    public function seats(): int
    {
        return (int) collect($this->get('tables'))->sum(fn (array $t) => $t['seats'] * $t['count']);
    }

    /** Why there are no online bookings that day, or null when there are. */
    public function blocked(CarbonImmutable $day): ?string
    {
        return collect($this->get('blocked'))->firstWhere('date', $day->toDateString())['reason'] ?? null;
    }
}
