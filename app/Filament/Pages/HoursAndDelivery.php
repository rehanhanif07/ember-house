<?php

namespace App\Filament\Pages;

use App\Support\Region;
use App\Enums\Ability;
use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Geo\Geocoder;
use App\Models\Order;
use App\Models\Reservation;
use App\Operations\Operations;
use App\Support\Money;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rule;

/** Opening hours, time slots, delivery and fees. Nothing changes until Save. */
class HoursAndDelivery extends Page
{
    public const DAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /** The buttons for each choice, and the unit after the number. */
    public const CHOICES = [
        'delivery_slot' => [[15, 30, 60], 'min'],
        'pickup_slot' => [[10, 15, 30], 'min'],
        'notice' => [[30, 45, 60, 90], 'min'],
        'last_order_before' => [[30, 45, 60, 75, 90], 'min'],
        'large_hours' => [[12, 24, 48], 'hours'],
    ];

    private const MAX_PER_WINDOW = 30;

    private const MAX_BANDS = 8;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?int $navigationSort = 8;

    protected static ?string $navigationLabel = 'Hours & delivery';

    protected static ?string $title = 'Hours & delivery';

    protected static ?string $slug = 'hours';

    protected ?string $subheading = 'Opening hours, time slots, delivery and fees';

    protected string $view = 'filament.pages.hours-and-delivery';

    /** @var array<string, mixed> */
    public array $ops = [];

    /** @var array{name: string, date: string, open: bool, from: string, to: string} */
    public array $holiday = [];

    public bool $addingHoliday = false;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::OperationsManage->value) ?? false;
    }

    /** canAccess only runs when the page opens; this covers every click after that. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function mount(): void
    {
        $this->ops = $this->saved();
        $this->cancelHoliday();
    }

    /** Editing a field clears its error. */
    public function updated(string $property): void
    {
        $this->resetValidation($property);
    }

    /** "day.3" for Wednesday, or "holiday". */
    public function toggle(string $switch): void
    {
        if ($switch === 'holiday') {
            $this->holiday['open'] = ! $this->holiday['open'];
        } elseif ($switch === 'tax_included') {
            $this->ops['tax_included'] = ! $this->ops['tax_included'];
        } elseif ($switch === 'pin_required') {
            $this->ops['pin_required'] = ! $this->ops['pin_required'];
        } elseif (isset($this->ops['week'][$day = (int) str($switch)->after('day.')->value()])) {
            $this->ops['week'][$day]['open'] = ! $this->ops['week'][$day]['open'];
        }
    }

    public function choose(string $key, int $value): void
    {
        if (in_array($value, self::CHOICES[$key][0] ?? [], true)) {
            $this->ops[$key] = $value;
        }
    }

    public function setUnit(string $unit): void
    {
        $this->ops['unit'] = $unit === 'km' ? 'km' : 'mi';
    }

    public function addBand(): void
    {
        if (count($this->ops['bands']) < self::MAX_BANDS) {
            $last = end($this->ops['bands']) ?: null;
            $this->ops['bands'][] = ['upto' => is_numeric($last['upto'] ?? null) ? (string) ((float) $last['upto'] + 3) : '3', 'fee' => ''];
        }
    }

    public function removeBand(int $index): void
    {
        unset($this->ops['bands'][$index]);
        $this->ops['bands'] = array_values($this->ops['bands']);
        $this->resetValidation();
    }

    public function changeLimit(int $by): void
    {
        $this->ops['per_window'] = max(1, min(self::MAX_PER_WINDOW, (int) $this->ops['per_window'] + ($by > 0 ? 1 : -1)));
    }

    public function addHoliday(): void
    {
        $this->validate([
            'holiday.name' => ['required', 'string', 'max:40'],
            'holiday.date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(config('ember.timezone'))->toDateString()],
            'holiday.open' => ['required', 'boolean'],
            'holiday.from' => ['required', 'in:'.implode(',', array_keys(self::opening()))],
            'holiday.to' => ['required', 'in:'.implode(',', array_keys(self::closing()))],
        ], ['holiday.name.*' => 'Name the day.', 'holiday.date.*' => 'Choose a date from today on.', '*' => 'Choose a time.']);

        if (collect($this->ops['holidays'])->contains('date', $this->holiday['date'])) {
            $this->addError('holiday.date', 'That date is already in the list.');

            return;
        }

        $this->ops['holidays'] = collect($this->ops['holidays'])->push($this->holiday)->sortBy('date')->values()->all();
        $this->cancelHoliday();
    }

    public function cancelHoliday(): void
    {
        $this->addingHoliday = false;
        $this->holiday = ['name' => '', 'date' => '', 'open' => false, 'from' => '12:00', 'to' => '20:00'];
        $this->resetValidation();
    }

    public function removeHoliday(int $index): void
    {
        unset($this->ops['holidays'][$index]);
        $this->ops['holidays'] = array_values($this->ops['holidays']);
    }

    /** Puts the restaurant's pin where its address is on the map. Save keeps it. */
    public function findPin(Geocoder $geocoder): void
    {
        $this->resetValidation(['ops.lat', 'ops.lng']);
        $found = $geocoder->find(config('ember.address').', '.config('ember.city_line'));

        if (! $found) {
            $this->addError('ops.lat', 'We couldn’t find '.config('ember.address').' on the map. Enter the numbers yourself: on openstreetmap.org, right-click the restaurant and choose “Show address”.');

            return;
        }

        $this->ops['lat'] = (string) round($found['lat'], 6);
        $this->ops['lng'] = (string) round($found['lng'], 6);
        Notification::make()->title('Pin found. Check it on the map, then save.')->success()->send();
    }

    public function save(Operations $operations): void
    {
        $money = ['required', 'numeric', 'decimal:0,2'];
        $opening = 'in:'.implode(',', array_keys(self::opening()));
        $closing = 'in:'.implode(',', array_keys(self::closing()));

        $data = $this->validate([
            'ops.week' => ['required', 'array:1,2,3,4,5,6,7', 'size:7'],
            'ops.week.*.open' => ['required', 'boolean'],
            'ops.week.*.from' => ['required', $opening],
            'ops.week.*.to' => ['required', $closing],
            'ops.holidays' => ['present', 'array', 'max:60'],
            'ops.holidays.*.name' => ['required', 'string', 'max:40'],
            'ops.holidays.*.date' => ['required', 'date_format:Y-m-d', 'distinct'],
            'ops.holidays.*.open' => ['required', 'boolean'],
            'ops.holidays.*.from' => ['required', $opening],
            'ops.holidays.*.to' => ['required', $closing],
            ...collect(self::CHOICES)->mapWithKeys(fn (array $c, string $key) => ["ops.{$key}" => ['required', 'integer', 'in:'.implode(',', $c[0])]]),
            'ops.per_window' => ['required', 'integer', 'between:1,'.self::MAX_PER_WINDOW],
            'ops.large_amount' => [...$money, 'between:1,10000'],
            'ops.delivery_fee' => [...$money, 'between:0,100'],
            'ops.free_over' => [...$money, 'between:1,10000'],
            'ops.min_order' => [...$money, 'between:0,1000'],
            'ops.tax' => ['required', 'numeric', 'decimal:0,3', 'between:0,30'],
            'ops.tax_included' => ['boolean'],
            'ops.tax_name' => ['required', 'string', 'max:12'],
            'ops.service_fee' => [...$money, 'between:0,100'],
            'ops.zips' => ['nullable', 'string', 'max:2000', 'regex:/^[A-Za-z0-9\s,\-]*$/'],
            'ops.unit' => ['required', 'in:mi,km'],
            'ops.road_factor' => ['required', 'numeric', 'decimal:0,2', 'between:1,2'],
            'ops.pin_required' => ['boolean'],
            'ops.bands' => ['present', 'array', 'max:'.self::MAX_BANDS],
            'ops.bands.*.upto' => ['required', 'numeric', 'between:0.1,100', 'distinct'],
            'ops.bands.*.fee' => [...$money, 'between:0,100'],
            'ops.lat' => ['nullable', Rule::requiredIf(fn () => $this->ops['bands'] !== [] || filled($this->ops['lng'])), 'numeric', 'between:-90,90'],
            'ops.lng' => ['nullable', Rule::requiredIf(fn () => $this->ops['bands'] !== [] || filled($this->ops['lat'])), 'numeric', 'between:-180,180'],
            'ops.currency' => ['required', 'string', 'max:4', 'regex:/^[^\d\s.,-][^\d.,-]{0,3}$/u'],
        ], [
            'ops.large_amount.*' => 'Use 1 to 10,000.',
            'ops.delivery_fee.*' => 'Use 0 to 100.',
            'ops.free_over.*' => 'Use 1 or more. For free delivery, make the fee 0.',
            'ops.min_order.*' => 'Use 0 to 1,000.',
            'ops.tax.*' => 'Use 0 to 30.',
            'ops.tax_name.*' => 'Name the tax, like VAT.',
            'ops.service_fee.*' => 'Use 0 to 100.',
            'ops.zips.*' => 'Use ZIP codes with commas between them.',
            'ops.bands.*.upto.distinct' => 'Each band needs a different distance.',
            'ops.bands.*.upto.*' => 'Use 0.1 to 100.',
            'ops.bands.*.fee.*' => 'Use 0 to 100.',
            'ops.lat.required' => 'Set where the restaurant is first.',
            'ops.lng.required' => 'Set where the restaurant is first.',
            'ops.currency.*' => 'Use up to 4 characters, like $, £, € or Rs.',
            'ops.road_factor.*' => 'Use 1 to 2, like 1.3.',
            'ops.lat.*' => 'Use a latitude from -90 to 90, like 31.5204.',
            'ops.lng.*' => 'Use a longitude from -180 to 180, like 74.3587.',
        ])['ops'];

        $today = now(config('ember.timezone'))->toDateString();

        foreach (['large_amount', 'delivery_fee', 'free_over', 'min_order', 'tax', 'service_fee'] as $key) {
            $data[$key] = (float) $data[$key];
        }

        foreach (['lat', 'lng'] as $key) {
            $data[$key] = ($data[$key] ?? '') === '' ? null : (float) $data[$key];
        }

        $data['currency'] = trim($data['currency']);
        $data['road_factor'] = (float) $data['road_factor'];
        $data['tax_included'] = (bool) $data['tax_included'];
        $data['tax_name'] = trim($data['tax_name']);
        $data['pin_required'] = (bool) $data['pin_required'];
        $data['bands'] = collect($data['bands'])->map(fn (array $b) => ['upto' => (float) $b['upto'], 'fee' => (float) $b['fee']])->sortBy('upto')->values()->all();

        $data['holidays'] = collect($data['holidays'])->where('date', '>=', $today)->sortBy('date')->values()->all();
        $data['zips'] = collect(explode(',', (string) ($data['zips'] ?? '')))->map(fn (string $z) => Operations::zip($z))->filter()->unique()->values()->all();

        $operations->save($data);
        $this->ops = $this->saved();

        Notification::make()->title('Settings saved. Checkout and the website now use the new rules.')->success()->send();

        if ($outside = $this->outsideHours($operations)) {
            Notification::make()->title('Some customers need a call')->body($outside)->warning()->persistent()->send();
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $o = $this->ops;
        $bands = $o['bands'];

        return [
            'opening' => self::opening(),
            'closing' => self::closing(),
            'holidays' => collect($o['holidays'])->map(fn (array $h) => [
                'name' => $h['name'],
                'date' => CarbonImmutable::parse($h['date'])->format('D, M j, Y'),
                'hours' => Operations::text($h),
            ]),
            'summary' => "Delivery in {$o['delivery_slot']}-min slots, pickup in {$o['pickup_slot']}-min slots. Orders over ".Money::format((float) $o['large_amount'])." need {$o['large_hours']} hours’ notice. "
                .($bands === [] ? 'Delivery for '.Money::format((float) $o['delivery_fee']) : 'Delivery by distance').', free over '.Money::format((float) $o['free_over']).match (true) {
                    $bands !== [] && is_numeric(end($bands)['upto'] ?? null) => ', up to '.(float) end($bands)['upto']." {$o['unit']} away.",
                    trim((string) $o['zips']) !== '' => ', to the '.Region::labels()['postcodes'].' listed.',
                    default => '.',
                },
            'dirty' => $this->saved() != $o,
        ];
    }

    /** Orders and bookings already made for a time we're no longer open. */
    private function outsideHours(Operations $operations): ?string
    {
        $tz = config('ember.timezone');
        $isOutside = function (CarbonImmutable $at) use ($operations) {
            $hours = $operations->hoursOn($at);
            $minute = $at->hour * 60 + $at->minute;

            return ! $hours || $minute < $hours['opens'] || $minute > $hours['closes'];
        };

        $orders = Order::query()->where('scheduled_for', '>', now())->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Completed->value])->get()
            ->filter(fn (Order $o) => $isOutside(CarbonImmutable::parse($o->scheduled_for)->setTimezone($tz)))->pluck('number');
        $bookings = Reservation::query()->where('starts_at', '>', now())->whereIn('status', ReservationStatus::holdingSeats())->get()
            ->filter(fn (Reservation $r) => $isOutside($r->localStart()))->pluck('reference');
        $all = $orders->concat($bookings);

        return $all->isEmpty() ? null : 'These are for times you’re now closed: '.$all->take(15)->join(', ').($all->count() > 15 ? ' and '.($all->count() - 15).' more' : '').'.';
    }

    /**
     * The settings as the form holds them.
     *
     * @return array<string, mixed>
     */
    private function saved(): array
    {
        $operations = app(Operations::class);
        $data = $operations->all();

        return [...$data, 'zips' => implode(', ', $data['zips']), ...collect(['lat', 'lng'])->mapWithKeys(fn (string $k) => [$k => isset($data[$k]) ? (string) $data[$k] : '']),
            'unit' => $operations->unit(),
            'road_factor' => (string) $operations->roadFactor(),
            'pin_required' => (bool) ($data['pin_required'] ?? true),
            'tax_included' => $operations->taxIncluded(),
            'tax_name' => $operations->taxName(),
            'bands' => collect($operations->bands())->map(fn (array $b) => ['upto' => (string) $b['upto'], 'fee' => number_format($b['fee'], 2, '.', '')])->all(),
            'currency' => Money::sign(),
        ];
    }

    /** @return array<string, string> half hours from 6 am to 11:30 pm */
    private static function opening(): array
    {
        return self::times(360, 1410);
    }

    /** @return array<string, string> half hours from 6:30 am to 3 am */
    private static function closing(): array
    {
        return self::times(390, 1620);
    }

    /** @return array<string, string> */
    private static function times(int $from, int $to): array
    {
        return collect(range($from, $to, 30))
            ->mapWithKeys(fn (int $m) => [sprintf('%02d:%02d', intdiv($m, 60) % 24, $m % 60) => Operations::time($m)])
            ->all();
    }
}
