<?php

namespace App\Http\Controllers;

use App\Enums\Occasion;
use App\Enums\ReservationStatus;
use App\Enums\Seating;
use App\Http\Requests\BookTableRequest;
use App\Models\Reservation;
use App\Notifications\ReservationConfirmed;
use App\Operations\Operations;
use App\Reservations\BookingRules;
use App\Reservations\CardHold;
use App\Reservations\TableAvailability;
use App\Support\Payments;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ReservationController extends Controller
{
    public function create(Request $request, TableAvailability $tables): Response
    {
        $user = $request->user();
        $c = app(BookingRules::class)->all();
        $tz = config('ember.timezone');

        return Inertia::render('reservations/create', [
            'dates' => collect($tables->bookableDates())->map(function (string $date, int $i) use ($tz) {
                $d = CarbonImmutable::createFromFormat('Y-m-d', $date, $tz);

                return [
                    'date' => $date,
                    'top' => match ($i) {
                        0 => 'Today',
                        1 => 'Tomorrow',
                        default => $d->format('D'),
                    },
                    'day' => $d->format('j'),
                    'month' => $d->format('M'),
                    'long' => ($i === 0 ? 'Today, ' : ($i === 1 ? 'Tomorrow, ' : '')).$d->format('D M j'),
                ];
            }),
            'seating' => collect(Seating::cases())->map(fn (Seating $s) => ['value' => $s->value, 'label' => $s->label(), 'hint' => $s->hint()]),
            'occasions' => collect(Occasion::cases())->map(fn (Occasion $o) => ['value' => $o->value, 'label' => $o->label()]),
            'contact' => $user ? ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone] : null,
            'rules' => [
                'online' => (bool) $c['online'],
                'maxParty' => (int) $c['max_party'],
                'cardHoldFrom' => Payments::cardEnabled() && $c['card_hold'] ? (int) $c['card_hold_from'] : null,
                'feePerGuest' => (float) $c['no_show_fee_per_guest'],
                'bookDaysAhead' => (int) $c['book_days_ahead'],
                'freeCancelHours' => (int) $c['free_cancel_hours'],
                'holdTableMinutes' => (int) $c['hold_table_minutes'],
            ],
            'restaurant' => [
                'address' => config('ember.address'),
                'phone' => config('ember.phone'),
                'hours' => app(Operations::class)->hours(),
            ],
        ]);
    }

    /** Times for a day and party size, for the booking form. */
    public function availability(Request $request, TableAvailability $tables): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', Rule::in($tables->bookableDates())],
            'party' => ['required', 'integer', 'min:1', 'max:'.app(BookingRules::class)->get('max_party')],
        ]);

        return response()->json(['sittings' => $tables->day($data['date'], (int) $data['party'])]);
    }

    public function store(BookTableRequest $request, TableAvailability $tables): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $needsCard = CardHold::requiredFor((int) $data['party_size']);

        if ($user->blocked_at) {
            throw ValidationException::withMessages(['minutes' => 'We can’t take online bookings from this account. Please call us.']);
        }

        // Lock so two guests can't take the last seats at the same moment.
        $reservation = DB::transaction(function () use ($data, $user, $tables, $needsCard) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('SELECT pg_advisory_xact_lock(?)', [crc32('reservations:'.$data['date'])]);
            }

            if ($problem = $tables->problem($data['date'], (int) $data['minutes'], (int) $data['party_size'])) {
                throw ValidationException::withMessages(['minutes' => $problem]);
            }

            return $user->reservations()->create([
                'party_size' => $data['party_size'],
                'starts_at' => CarbonImmutable::createFromFormat('Y-m-d', $data['date'], config('ember.timezone'))
                    ->startOfDay()->addMinutes((int) $data['minutes'])->utc(),
                'status' => $needsCard ? ReservationStatus::AwaitingCard : ReservationStatus::Confirmed,
                'seating' => $data['seating'],
                'occasion' => $data['occasion'] ?? null,
                'high_chair' => $request->boolean('high_chair'),
                'accessible' => $request->boolean('accessible'),
                'notes' => $data['notes'] ?? null,
                'contact_name' => $data['contact_name'],
                'contact_phone' => $data['contact_phone'],
                'contact_email' => $data['contact_email'],
                'card_hold' => $needsCard ? 'pending' : 'none',
                'no_show_fee' => $needsCard ? app(BookingRules::class)->get('no_show_fee_per_guest') : 0,
            ]);
        });

        if (blank($user->phone)) {
            $user->forceFill(['phone' => $data['contact_phone']])->save();
        }

        if ($needsCard) {
            return to_route('reservations.card', $reservation);
        }

        $user->notify(new ReservationConfirmed($reservation));

        return to_route('reservations.show', $reservation);
    }

    public function show(Reservation $reservation): Response
    {
        Gate::authorize('view', $reservation);

        $start = $reservation->localStart();
        $today = CarbonImmutable::now(config('ember.timezone'))->startOfDay();
        $days = (int) $today->diffInDays($start->startOfDay());

        return Inertia::render('reservations/show', [
            'reservation' => [
                'reference' => $reservation->reference,
                'status' => $reservation->status->value,
                'statusLabel' => $reservation->status->label(),
                'firstName' => str($reservation->contact_name)->before(' ')->value(),
                'partySize' => $reservation->party_size,
                'date' => ($days === 0 ? 'Today, ' : ($days === 1 ? 'Tomorrow, ' : '')).$start->format('D M j'),
                'time' => $start->format('g:i a'),
                'seating' => $reservation->seating->label(),
                'occasion' => $reservation->occasion?->label(),
                'cardLabel' => $reservation->hasCardHold() ? $reservation->card_label : null,
                'noShowFee' => $reservation->noShowFeeTotal(),
                'canCancel' => $reservation->canBeCancelledByGuest(),
                'awaitingCard' => $reservation->status === ReservationStatus::AwaitingCard,
            ],
            'restaurant' => ['address' => config('ember.address'), 'phone' => config('ember.phone')],
            'holdTableMinutes' => (int) app(BookingRules::class)->get('hold_table_minutes'),
        ]);
    }

    public function cancel(Reservation $reservation): RedirectResponse
    {
        Gate::authorize('view', $reservation);

        if (! $reservation->canBeCancelledByGuest()) {
            return back()->withErrors(['reservation' => 'This booking can no longer be cancelled online. Please call us.']);
        }

        $reservation->forceFill(['status' => ReservationStatus::Cancelled, 'cancelled_at' => now()])->save();

        return to_route('reservations.show', $reservation);
    }

    /** Card hold step for bigger groups (Stripe Payment Element, setup mode). */
    public function card(Reservation $reservation, CardHold $hold): Response|RedirectResponse
    {
        Gate::authorize('view', $reservation);

        if ($reservation->status !== ReservationStatus::AwaitingCard || ! Payments::cardEnabled()) {
            return to_route('reservations.show', $reservation);
        }

        return Inertia::render('reservations/card', [
            'reservation' => [
                'reference' => $reservation->reference,
                'partySize' => $reservation->party_size,
                'when' => $reservation->localStart()->format('D M j · g:i a'),
                'noShowFee' => $reservation->noShowFeeTotal(),
            ],
            'stripeKey' => config('cashier.key'),
            'clientSecret' => $hold->clientSecret($reservation),
            'holdTableMinutes' => (int) app(BookingRules::class)->get('hold_table_minutes'),
            'freeCancelHours' => (int) app(BookingRules::class)->get('free_cancel_hours'),
        ]);
    }

    public function cardReturn(Reservation $reservation, CardHold $hold): RedirectResponse
    {
        Gate::authorize('view', $reservation);

        if (Payments::cardEnabled()) {
            $hold->complete($reservation);
        }

        return to_route($reservation->fresh()->status === ReservationStatus::AwaitingCard ? 'reservations.card' : 'reservations.show', $reservation);
    }
}
