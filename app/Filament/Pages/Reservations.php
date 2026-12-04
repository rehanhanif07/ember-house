<?php

namespace App\Filament\Pages;

use App\Enums\ReservationStatus;
use App\Models\ContactMessage;
use App\Models\Reservation;
use App\Reservations\BookingRules;
use App\Reservations\CardHold;
use App\Support\Money;
use App\Support\Payments;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/**
 * Bookings by day, no-show fees and private dining enquiries for the floor team, plus
 * the booking rules for whoever has "Reservation rules". Rules change only on Save.
 */
class Reservations extends Page
{
    /** @var array<string, array{label: string, options: array<int, string>}> */
    public const CHOICES = [
        'max_party' => ['label' => 'Largest party online', 'options' => [4 => 'Up to 4 guests', 6 => 'Up to 6 guests', 8 => 'Up to 8 guests', 10 => 'Up to 10 guests', 12 => 'Up to 12 guests']],
        'book_days_ahead' => ['label' => 'Book up to', 'options' => [7 => '7 days ahead', 14 => '14 days ahead', 30 => '30 days ahead', 60 => '60 days ahead']],
        'slot_minutes' => ['label' => 'Booking times', 'options' => [15 => 'Every 15 minutes', 30 => 'Every 30 minutes']],
        'sitting_minutes' => ['label' => 'Table time', 'options' => [60 => '1 hour', 90 => '1.5 hours', 120 => '2 hours']],
        'hold_table_minutes' => ['label' => 'Hold a late table for', 'options' => [10 => '10 minutes', 15 => '15 minutes', 20 => '20 minutes', 30 => '30 minutes']],
        'free_cancel_hours' => ['label' => 'Free cancellation', 'options' => [1 => 'Up to 1 hour before', 2 => 'Up to 2 hours before', 4 => 'Up to 4 hours before', 24 => 'Up to 24 hours before']],
    ];

    public const CARD_FROM = [4 => '4 or more guests', 5 => '5 or more guests', 6 => '6 or more guests', 8 => '8 or more guests'];

    /** What the page edits; everything else in the rules stays as it is. */
    private const EDITED = ['online', 'max_party', 'book_days_ahead', 'slot_minutes', 'sitting_minutes', 'hold_table_minutes', 'free_cancel_hours', 'card_hold', 'card_hold_from', 'no_show_fee_per_guest', 'per_slot', 'tables', 'blocked'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'reservations';

    protected ?string $subheading = 'Bookings, table rules and private dining';

    protected string $view = 'filament.pages.reservations';

    public string $day = '';

    /** The question that's open, like "charge-12". */
    public string $asking = '';

    /** @var array<string, mixed> */
    public array $rules = [];

    /** @var array{date: string, reason: string} */
    public array $block = ['date' => '', 'reason' => ''];

    public bool $addingBlock = false;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Reservation::class) ?? false;
    }

    /** canAccess only runs when the page opens; this covers every click after that. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function mount(): void
    {
        $this->day = now(config('ember.timezone'))->toDateString();
        $this->rules = $this->saved();
    }

    /** Editing a field clears its error. */
    public function updated(string $property): void
    {
        $this->resetValidation($property);
        $this->asking = '';
    }

    public function pickDay(string $day): void
    {
        $this->day = $day;
        $this->asking = '';
    }

    public function ask(string $what): void
    {
        $this->asking = $what;
    }

    // ---- bookings ----

    public function move(int $id, string $to): void
    {
        $booking = Reservation::query()->findOrFail($id);
        Gate::authorize('checkIn', $booking);
        $status = ReservationStatus::tryFrom($to);
        $this->asking = '';

        if (! in_array($status, [ReservationStatus::Seated, ReservationStatus::Completed, ReservationStatus::NoShow], true) || ! $booking->moveTo($status)) {
            Notification::make()->title('That booking has already changed')->warning()->send();
        }
    }

    public function cancelBooking(int $id): void
    {
        $booking = Reservation::query()->findOrFail($id);
        Gate::authorize('update', $booking);
        $this->asking = '';

        if ($booking->isUpcoming()) {
            $booking->forceFill(['status' => ReservationStatus::Cancelled, 'cancelled_at' => now()])->save();
            Notification::make()->title("{$booking->contact_name}’s booking is cancelled. Let them know: we don’t email them.")->success()->send();
        }
    }

    public function charge(int $id, CardHold $hold): void
    {
        $this->fee($id, fn (Reservation $r) => $hold->chargeNoShow($r), fn (Reservation $r) => 'Charged '.Money::format($r->noShowFeeTotal())." to {$r->contact_name}’s {$r->card_label}");
    }

    /** Let the card go: before the meal, or instead of charging for a no-show. */
    public function release(int $id, CardHold $hold): void
    {
        $this->fee($id, fn (Reservation $r) => $hold->release($r), fn (Reservation $r) => "{$r->contact_name}’s card won’t be charged");
    }

    public function markReplied(int $id): void
    {
        $this->authorizeRules();
        $this->enquiries()->findOrFail($id)->forceFill(['handled_at' => now()])->save();
        Notification::make()->title('Marked as replied')->success()->send();
    }

    // ---- rules ----

    public function toggle(string $switch): void
    {
        $this->authorizeRules();

        if (in_array($switch, ['online', 'card_hold'], true)) {
            $this->rules[$switch] = ! $this->rules[$switch];
        }
    }

    public function changeTable(int $index, int $by): void
    {
        $this->authorizeRules();

        if (isset($this->rules['tables'][$index])) {
            $this->rules['tables'][$index]['count'] = max(0, min(50, (int) $this->rules['tables'][$index]['count'] + ($by > 0 ? 1 : -1)));
        }
    }

    public function changePerSlot(int $by): void
    {
        $this->authorizeRules();
        $this->rules['per_slot'] = max(4, min(60, (int) $this->rules['per_slot'] + ($by > 0 ? 2 : -2)));
        $this->resetValidation('rules.per_slot');
    }

    public function addBlock(): void
    {
        $this->authorizeRules();
        $this->validate([
            'block.date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(config('ember.timezone'))->toDateString()],
            'block.reason' => ['required', 'string', 'max:80'],
        ], ['block.date.*' => 'Choose a date from today on.', 'block.reason.*' => 'Say why, for your team.']);

        if (collect($this->rules['blocked'])->contains('date', $this->block['date'])) {
            $this->addError('block.date', 'That date is already in the list.');

            return;
        }

        $this->rules['blocked'] = collect($this->rules['blocked'])->push($this->block)->sortBy('date')->values()->all();
        $this->cancelBlock();
    }

    public function cancelBlock(): void
    {
        $this->reset('block', 'addingBlock');
        $this->resetValidation();
    }

    public function removeBlock(int $index): void
    {
        $this->authorizeRules();
        unset($this->rules['blocked'][$index]);
        $this->rules['blocked'] = array_values($this->rules['blocked']);
    }

    public function save(BookingRules $rules): void
    {
        $this->authorizeRules();

        $data = $this->validate([
            'rules.online' => ['required', 'boolean'],
            ...collect(self::CHOICES)->mapWithKeys(fn (array $c, string $key) => ["rules.{$key}" => ['required', 'integer', 'in:'.implode(',', array_keys($c['options']))]]),
            'rules.card_hold' => ['required', 'boolean'],
            'rules.card_hold_from' => ['required', 'integer', 'in:'.implode(',', array_keys(self::CARD_FROM))],
            'rules.no_show_fee_per_guest' => ['required', 'numeric', 'decimal:0,2', 'between:1,200'],
            'rules.per_slot' => ['required', 'integer', 'between:4,60', 'gte:rules.max_party'],
            'rules.tables' => ['required', 'array', 'max:20'],
            'rules.tables.*.name' => ['required', 'string', 'max:60'],
            'rules.tables.*.seats' => ['required', 'integer', 'between:1,20'],
            'rules.tables.*.count' => ['required', 'integer', 'between:0,50'],
            'rules.blocked' => ['present', 'array', 'max:100'],
            'rules.blocked.*.date' => ['required', 'date_format:Y-m-d', 'distinct'],
            'rules.blocked.*.reason' => ['required', 'string', 'max:80'],
        ], [
            'rules.no_show_fee_per_guest.*' => 'Use 1 to 200.',
            'rules.per_slot.*' => 'This must fit your largest party.',
        ])['rules'];

        $today = now(config('ember.timezone'))->toDateString();

        foreach ([...array_keys(self::CHOICES), 'card_hold_from', 'per_slot'] as $key) {
            $data[$key] = (int) $data[$key];
        }

        $data['no_show_fee_per_guest'] = (float) $data['no_show_fee_per_guest'];
        $data['blocked'] = collect($data['blocked'])->where('date', '>=', $today)->sortBy('date')->values()->all();
        $rules->save($data);
        $this->rules = $this->saved();

        Notification::make()->title('Booking rules saved. The website booking form now uses them.')->success()->send();

        $already = Reservation::query()->where('starts_at', '>', now())->whereIn('status', ReservationStatus::holdingSeats())->get()
            ->filter(fn (Reservation $r) => $rules->blocked($r->localStart()) !== null);

        if ($already->isNotEmpty()) {
            Notification::make()
                ->title('Some blocked dates already have bookings')
                ->body('They still stand unless you cancel them: '.$already->take(15)->map(fn (Reservation $r) => "{$r->reference} ({$r->localStart()->format('M j')})")->join(', ').'.')
                ->warning()->persistent()->send();
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $tz = config('ember.timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $day = $this->chosenDay($today);
        $bookings = Reservation::query()
            ->where('starts_at', '>=', $day->utc())->where('starts_at', '<', $day->addDay()->utc())
            ->orderBy('starts_at')->get();
        $expected = $bookings->whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::Arrived, ReservationStatus::Seated]);
        $done = $bookings->whereIn('status', [ReservationStatus::Completed, ReservationStatus::NoShow])->count();
        $held = $bookings->filter(fn (Reservation $r) => $r->hasCardHold() && $r->isUpcoming());
        $canEdit = $this->canEditRules();
        $r = $this->rules;

        return [
            'stats' => $this->stats($today),
            'days' => collect(range(0, 6))->map(fn (int $i) => ['date' => $today->addDays($i)->toDateString(), 'label' => match ($i) {
                0 => 'Today',
                1 => 'Tomorrow',
                default => $today->addDays($i)->format('D j'),
            }]),
            'dayLabel' => $bookings->isEmpty()
                ? $day->format('D, M j')
                : $bookings->count().' '.str('booking')->plural($bookings->count()).' · '.(int) $expected->sum('party_size').' guests expected'.($done ? " · {$done} finished or no-show" : ''),
            'bookings' => $bookings->map(fn (Reservation $b) => $this->row($b)),
            'holds' => $held->isEmpty() ? null : $held->count().' card '.str('hold')->plural($held->count()).' · '.Money::format($held->sum(fn (Reservation $b) => $b->noShowFeeTotal()), 0).' protected',
            'canEdit' => $canEdit,
            'enquiries' => $canEdit ? $this->enquiries()->latest()->limit(10)->get() : collect(),
            'newEnquiries' => $canEdit ? $this->enquiries()->whereNull('handled_at')->count() : 0,
            'stripe' => Payments::cardEnabled(),
            'seats' => collect($r['tables'])->sum(fn (array $t) => $t['seats'] * $t['count']),
            'summary' => $r['online']
                ? "Online bookings for up to {$r['max_party']} guests, {$r['book_days_ahead']} days ahead. Tables held {$r['hold_table_minutes']} min. Free cancellation up to {$r['free_cancel_hours']} ".str('hour')->plural((int) $r['free_cancel_hours']).' before.'
                : 'Online bookings are off.',
            'dirty' => $this->saved() != $r,
        ];
    }

    /** @return array<string, mixed> */
    private function row(Reservation $b): array
    {
        $fee = Money::format($b->noShowFeeTotal());
        $canCheckIn = Gate::allows('checkIn', $b);
        $canFee = Gate::allows('chargeNoShow', $b) && Payments::cardEnabled();

        return [
            'id' => $b->id,
            'time' => $b->localStart()->format('g:i a'),
            'name' => $b->contact_name,
            'details' => $b->party_size.' '.str('guest')->plural($b->party_size).' · '.$b->seating->label().' · '.$b->contact_phone,
            'note' => collect([$b->occasion?->label(), $b->high_chair ? 'High chair' : null, $b->accessible ? 'Accessible table' : null, $b->notes])->filter()->join(' · '),
            'status' => $b->status->label(),
            'tone' => match ($b->status) {
                ReservationStatus::Seated => 'good',
                ReservationStatus::NoShow => 'bad',
                ReservationStatus::Completed, ReservationStatus::Cancelled => 'plain',
                default => 'warn',
            },
            'fee' => $fee,
            'card' => $b->card_label,
            'hold' => match (true) {
                $b->no_show_charged_at !== null => $b->no_show_charge_id ? ['Fee charged · '.$fee, 'good'] : ['Check this charge in Stripe', 'bad'],
                $b->card_hold === 'released' => [$b->status === ReservationStatus::NoShow ? 'Fee waived' : 'Hold released', 'plain'],
                $b->canChargeNoShowFee() => ['No-show fee due', 'bad'],
                $b->hasCardHold() && $b->isActive() => ['Card held', 'warn'],
                $b->hasCardHold() => ['Nothing charged', 'plain'],
                $b->card_hold === 'pending' && $b->status === ReservationStatus::AwaitingCard => ['Waiting for card', 'warn'],
                default => null,
            },
            'canCharge' => $canFee && $b->canChargeNoShowFee(),
            'canRelease' => $canFee && $b->hasCardHold() && $b->isActive(),
            'canSeat' => $canCheckIn && in_array($b->status, [ReservationStatus::Confirmed, ReservationStatus::Arrived], true),
            'canFinish' => $canCheckIn && $b->status === ReservationStatus::Seated,
            'canNoShow' => $canCheckIn && $b->status === ReservationStatus::Confirmed && $b->starts_at->isPast(),
            'canCancel' => $b->isUpcoming() && Gate::allows('update', $b),
        ];
    }

    /** @return array<string, string> label → value */
    private function stats(CarbonImmutable $today): array
    {
        $real = Reservation::query()->whereNotIn('status', [ReservationStatus::Cancelled->value, ReservationStatus::AwaitingCard->value]);
        $month = (clone $real)->where('starts_at', '>=', $today->startOfMonth()->utc())->where('starts_at', '<', $today->startOfMonth()->addMonth()->utc())->get(['status', 'party_size']);
        $missed = $month->where('status', ReservationStatus::NoShow)->count();
        $busiest = (clone $real)->whereBetween('starts_at', [$today->subDays(90)->utc(), now()])->get(['starts_at'])
            ->countBy(fn (Reservation $r) => $r->localStart()->format('D'))->sortDesc()->take(2)->keys();

        return [
            'bookings this month' => (string) $month->count(),
            'no-shows'.($month->isNotEmpty() ? ' ('.round($missed / $month->count() * 100, 1).'%)' : '') => (string) $missed,
            'average party size' => $month->isEmpty() ? '–' : number_format((float) $month->avg('party_size'), 1),
            'busiest days' => $busiest->join(', ') ?: '–',
        ];
    }

    private function chosenDay(CarbonImmutable $today): CarbonImmutable
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->day) && strtotime($this->day)
            ? CarbonImmutable::parse($this->day, $today->timezone)->startOfDay()
            : $today;
    }

    /** @return Builder<ContactMessage> */
    private function enquiries(): Builder
    {
        return ContactMessage::query()->where('topic', 'events');
    }

    /** @return array<string, mixed> */
    private function saved(): array
    {
        return Collection::make(app(BookingRules::class)->all())->only(self::EDITED)->all();
    }

    private function canEditRules(): bool
    {
        return auth()->user()?->can('reservations.manage') ?? false;
    }

    private function authorizeRules(): void
    {
        abort_unless($this->canEditRules(), 403);
    }

    private function fee(int $id, Closure $change, Closure $done): void
    {
        $booking = Reservation::query()->findOrFail($id);
        Gate::authorize('chargeNoShow', $booking);
        $this->asking = '';

        try {
            $change($booking);
            Notification::make()->title($done($booking))->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
        }
    }
}
