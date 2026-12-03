<?php

namespace App\Http\Controllers\Staff;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Reservation;
use App\Support\StaffToday;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Today at a glance: scheduled orders with their cooking times, and the day's bookings. */
class TodayController extends Controller
{
    public function __invoke(): Response
    {
        $tz = config('ember.timezone');
        $start = CarbonImmutable::now($tz)->startOfDay();
        $day = [$start->utc(), $start->addDay()->subSecond()->utc()];

        $orders = Order::query()
            ->whereBetween('scheduled_for', $day)
            ->whereNotIn('status', [OrderStatus::AwaitingPayment->value, OrderStatus::Cancelled->value])
            ->with('items')
            ->orderBy('scheduled_for')
            ->get();

        $bookings = Reservation::query()
            ->whereBetween('starts_at', $day)
            ->whereNotIn('status', [ReservationStatus::AwaitingCard->value, ReservationStatus::Cancelled->value])
            ->orderBy('starts_at')
            ->get();

        $expected = $bookings->where('status', '!=', ReservationStatus::NoShow);

        return Inertia::render('staff/today', [
            'serverNow' => CarbonImmutable::now()->toIso8601String(),
            'today' => StaffToday::get(),
            'scheduled' => $orders->map(fn (Order $o) => [
                'number' => $o->number,
                'time' => $o->scheduled_for->setTimezone($tz)->format('g:i a'),
                'customer' => $o->contact_name,
                'type' => $o->fulfilment === Fulfilment::Delivery ? 'Delivery' : 'Pickup',
                'large' => $o->isLarge(),
                'items' => $o->items->map(fn (OrderItem $i) => $i->quantity.'× '.$i->name)->join(', '),
                'total' => (float) $o->total,
                'cookAt' => $o->cookingStartsAt()->setTimezone($tz)->format('g:i a'),
                'cookAtIso' => $o->cookingStartsAt()->toIso8601String(),
                'started' => $o->status !== OrderStatus::Received,
                'statusLabel' => $o->status === OrderStatus::Preparing ? 'In the kitchen' : $o->status->label(),
            ]),
            'bookings' => $bookings->map(fn (Reservation $r) => [
                'reference' => $r->reference,
                'time' => $r->localStart()->format('g:i a'),
                'startsAt' => $r->starts_at->toIso8601String(),
                'name' => $r->contact_name,
                'phone' => $r->contact_phone,
                'partySize' => $r->party_size,
                'seating' => $r->seating->label(),
                'note' => collect([
                    $r->occasion?->label(),
                    $r->high_chair ? 'High chair' : null,
                    $r->accessible ? 'Wheelchair-accessible table' : null,
                    $r->notes,
                ])->filter()->join(' · ') ?: null,
                'status' => $r->status->value,
                'cardHeld' => $r->hasCardHold(),
            ]),
            'expected' => ['bookings' => $expected->count(), 'guests' => (int) $expected->sum('party_size')],
        ]);
    }

    /** Move a booking on: arrived, seated, finished or no-show. */
    public function booking(Request $request, Reservation $reservation): RedirectResponse
    {
        Gate::authorize('checkIn', $reservation);

        $data = $request->validate(['status' => ['required', Rule::enum(ReservationStatus::class)]]);

        if (! $reservation->moveTo(ReservationStatus::from($data['status']))) {
            return back()->withErrors(['board' => "{$reservation->contact_name}’s booking has already changed. It’s now “{$reservation->status->label()}”."]);
        }

        return back();
    }
}
