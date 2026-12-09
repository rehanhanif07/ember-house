<?php

namespace App\Operations;

use App\Support\Region;
use App\Enums\Fulfilment;
use App\Models\OperationsSettings;
use Carbon\CarbonImmutable;

/**
 * Opening hours, time slots, delivery and fees, as set in Admin → Hours & delivery.
 * config('ember.operations') has the values used until someone saves that page.
 * One instance per request, so the settings are read once.
 *
 * Minutes count from midnight at the start of the day, so a 1 am close is 1500.
 */
class Operations
{
    /** Online orders stay within one calendar day, even on nights that close after midnight. */
    private const LATEST_ORDER = 1425;

    /** @var array<string, mixed>|null */
    private ?array $data = null;

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->data ??= [...config('ember.operations'), ...(OperationsSettings::query()->oldest('id')->first()?->data ?? [])];
    }

    /** @param  array<string, mixed>  $data */
    public function save(array $data): void
    {
        $row = OperationsSettings::query()->oldest('id')->first() ?? new OperationsSettings;
        $row->fill(['data' => $data])->save();
        $this->data = null;
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key];
    }

    /**
     * When the restaurant is open that day, or null when it's closed. Holidays win over the usual week.
     *
     * @return array{opens: int, closes: int}|null
     */
    public function hoursOn(CarbonImmutable $day): ?array
    {
        $holiday = collect($this->get('holidays'))->firstWhere('date', $day->toDateString());

        return self::span($holiday ?? $this->get('week')[$day->isoWeekday()]);
    }

    /**
     * First and last time for online orders that day, or null when there are none.
     *
     * @return array{opens: int, last: int}|null
     */
    public function orderingOn(CarbonImmutable $day): ?array
    {
        $hours = $this->hoursOn($day);

        if (! $hours) {
            return null;
        }

        $last = min($hours['closes'] - (int) $this->get('last_order_before'), self::LATEST_ORDER);

        return $last >= $hours['opens'] ? ['opens' => $hours['opens'], 'last' => $last] : null;
    }

    public function slotMinutes(Fulfilment $fulfilment): int
    {
        return (int) $this->get($fulfilment === Fulfilment::Delivery ? 'delivery_slot' : 'pickup_slot');
    }

    /** No list means we deliver anywhere. 62701-1234 counts as 62701. */
    public function deliversTo(?string $zip): bool
    {
        $zips = $this->get('zips');
        $code = self::zip((string) $zip);

        if ($zips === [] || in_array($code, $zips, true)) {
            return true;
        }

        // UK: an area like "SE1" covers every postcode in it. The last 3 characters are the street part.
        return Region::uk() && strlen($code) > 4 && in_array(substr($code, 0, -3), $zips, true);
    }

    /**
     * Delivery fee by distance, nearest first. Empty means one flat fee.
     *
     * @return array<int, array{upto: float, fee: float}>
     */
    public function bands(): array
    {
        return collect($this->all()['bands'] ?? [])
            ->map(fn (array $b) => ['upto' => (float) $b['upto'], 'fee' => (float) $b['fee']])
            ->sortBy('upto')
            ->values()
            ->all();
    }

    /** 'mi' or 'km'. */
    public function unit(): string
    {
        return ($this->all()['unit'] ?? 'mi') === 'km' ? 'km' : 'mi';
    }

    /** UK/AU: tax is already in the prices (and shown as included), not added on top. */
    public function taxIncluded(): bool
    {
        return (bool) ($this->all()['tax_included'] ?? false);
    }

    /** "VAT", "GST" or "Tax". */
    public function taxName(): string
    {
        return trim((string) ($this->all()['tax_name'] ?? '')) ?: 'Tax';
    }

    /** Straight line × this ≈ the distance by road. 1 is a straight line. */
    public function roadFactor(): float
    {
        return min(2.0, max(1.0, (float) ($this->all()['road_factor'] ?? 1.3)));
    }

    /** Whether a new delivery address must have a pin. Only when there's a map to pin it on. */
    public function pinRequired(): bool
    {
        return (bool) ($this->all()['pin_required'] ?? true) && $this->pin() !== null;
    }

    /** @return array{lat: float, lng: float}|null where the restaurant is on the map */
    public function pin(): ?array
    {
        $all = $this->all();

        return isset($all['lat'], $all['lng']) && $all['lat'] !== '' && $all['lng'] !== ''
            ? ['lat' => (float) $all['lat'], 'lng' => (float) $all['lng']]
            : null;
    }

    public static function zip(string $zip): string
    {
        return str($zip)->upper()->before('-')->replaceMatches('/\s+/', '')->value();
    }

    /**
     * The usual week, with equal days together: "Mon–Thu · 12 pm – 11 pm".
     *
     * @return array<int, string>
     */
    public function week(): array
    {
        $names = [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $groups = [];

        foreach ($names as $day => $name) {
            $text = self::text($this->get('week')[$day]);
            $last = array_key_last($groups);

            if ($last !== null && $groups[$last]['text'] === $text) {
                $groups[$last]['to'] = $name;
            } else {
                $groups[] = ['from' => $name, 'to' => $name, 'text' => $text];
            }
        }

        return array_map(fn (array $g) => ($g['from'] === $g['to'] ? $g['from'] : "{$g['from']}–{$g['to']}")." · {$g['text']}", $groups);
    }

    /** @return array<int, array{day: string, time: string, today: bool}> this week's days; today includes a holiday */
    public function days(): array
    {
        $today = CarbonImmutable::now(config('ember.timezone'));
        $holiday = collect($this->get('holidays'))->firstWhere('date', $today->toDateString());

        return array_map(fn (string $name, int $day) => [
            'day' => $name,
            'time' => self::text($day === $today->isoWeekday() && $holiday ? $holiday : $this->get('week')[$day]),
            'today' => $day === $today->isoWeekday(),
        ], ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'], range(1, 7));
    }

    /** @return array<int, array{name: string, date: string, time: string}> from today on */
    public function holidays(): array
    {
        return collect($this->get('holidays'))
            ->where('date', '>=', CarbonImmutable::now(config('ember.timezone'))->toDateString())
            ->sortBy('date')
            ->take(8)
            ->map(fn (array $h) => ['name' => $h['name'], 'date' => CarbonImmutable::parse($h['date'])->format('M j'), 'time' => self::text($h)])
            ->values()
            ->all();
    }

    /** @return array{open: bool, label: string} "Open now · closes 11 pm" */
    public function status(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now(config('ember.timezone'));
        $minute = $now->hour * 60 + $now->minute;
        $today = $this->hoursOn($now);
        $yesterday = $this->hoursOn($now->subDay());

        // Still open from last night.
        if ($yesterday && $minute + 1440 < $yesterday['closes']) {
            return ['open' => true, 'label' => 'Open now · closes '.self::time($yesterday['closes'])];
        }

        if ($today && $minute >= $today['opens'] && $minute < $today['closes']) {
            return ['open' => true, 'label' => 'Open now · closes '.self::time($today['closes'])];
        }

        if ($today && $minute < $today['opens']) {
            return ['open' => false, 'label' => 'Closed · opens at '.self::time($today['opens'])];
        }

        foreach (range(1, 7) as $ahead) {
            if ($hours = $this->hoursOn($now->addDays($ahead))) {
                return ['open' => false, 'label' => 'Closed · opens '.($ahead === 1 ? 'tomorrow' : $now->addDays($ahead)->format('l')).' at '.self::time($hours['opens'])];
            }
        }

        return ['open' => false, 'label' => 'Closed'];
    }

    /**
     * The usual week plus holidays in the next two weeks.
     *
     * @return array<int, string>
     */
    public function hours(): array
    {
        $today = CarbonImmutable::now(config('ember.timezone'));
        $soon = collect($this->get('holidays'))
            ->whereBetween('date', [$today->toDateString(), $today->addDays(14)->toDateString()])
            ->sortBy('date')
            ->map(fn (array $h) => "{$h['name']}, ".CarbonImmutable::parse($h['date'])->format('M j').' · '.self::text($h))
            ->values();

        return [...$this->week(), ...$soon];
    }

    /** @param  array{open: bool, from: string, to: string}  $day */
    public static function text(array $day): string
    {
        $span = self::span($day);

        return $span ? self::time($span['opens']).' – '.self::time($span['closes']) : 'Closed';
    }

    /** 720 becomes "12 pm", 1290 becomes "9:30 pm". */
    public static function time(int $minutes): string
    {
        return CarbonImmutable::createFromTime(intdiv($minutes, 60) % 24, $minutes % 60)->format($minutes % 60 ? 'g:i a' : 'g a');
    }

    public static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }

    /**
     * A closing time at or before the opening time is after midnight.
     *
     * @param  array{open: bool, from: string, to: string}  $day
     * @return array{opens: int, closes: int}|null
     */
    private static function span(array $day): ?array
    {
        if (! $day['open']) {
            return null;
        }

        $opens = self::minutes($day['from']);
        $closes = self::minutes($day['to']);

        return ['opens' => $opens, 'closes' => $closes <= $opens ? $closes + 1440 : $closes];
    }
}
