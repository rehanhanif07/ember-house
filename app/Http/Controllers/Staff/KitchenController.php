<?php

namespace App\Http\Controllers\Staff;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The kitchen display: tickets for orders on the fire, what's coming up next,
 * and an "all day" count of everything still to cook.
 */
class KitchenController extends Controller
{
    /** Scheduled orders show up this long before they're due. */
    private const SCHEDULED_LEAD_MINUTES = 30;

    /** Used when none of the dishes on a ticket has a prep time. */
    private const DEFAULT_PREP_MINUTES = 20;

    public function __invoke(Request $request): Response
    {
        $tz = config('ember.timezone');
        $now = CarbonImmutable::now();
        $todayStart = $now->setTimezone($tz)->startOfDay()->utc();

        $cooking = Order::query()
            ->where('status', OrderStatus::Preparing->value)
            ->with('items.dish')
            ->orderBy('preparing_at')
            ->get();

        $upNext = Order::query()
            ->where('status', OrderStatus::Received->value)
            ->where(fn ($query) => $query->whereNull('scheduled_for')
                ->orWhere('scheduled_for', '<=', $now->addMinutes(self::SCHEDULED_LEAD_MINUTES)))
            ->with('items.dish')
            ->orderByRaw('coalesce(scheduled_for, placed_at)')
            ->get();

        $finishedToday = Order::query()
            ->where('status', OrderStatus::Completed->value)
            ->where('completed_at', '>=', $todayStart);

        return Inertia::render('staff/kitchen', [
            'canManageOrders' => $request->user()->can('orders.manage'),
            'serverNow' => $now->toIso8601String(),
            'tickets' => $cooking->map(fn (Order $o) => [
                ...$this->ticket($o),
                'since' => ($o->preparing_at ?? $o->placed_at)?->toIso8601String(),
            ]),
            'upNext' => $upNext->map(fn (Order $o) => [
                ...$this->ticket($o),
                'due' => $o->scheduled_for ? 'Due '.$o->scheduled_for->setTimezone($tz)->format('g:i a') : 'ASAP',
                'waitingSince' => $o->placed_at?->toIso8601String(),
            ]),
            'today' => [
                'date' => $now->setTimezone($tz)->format('l, F j'),
                'completed' => (clone $finishedToday)->count(),
                'revenue' => (float) (clone $finishedToday)->sum('total'),
            ],
        ]);
    }

    public function start(Order $order): RedirectResponse
    {
        if ($order->status === OrderStatus::Received) {
            $order->moveTo(OrderStatus::Preparing);
        }

        return back();
    }

    /** Ticket done: the food is ready for the rider or the counter. */
    public function bump(Order $order): RedirectResponse
    {
        if ($order->status === OrderStatus::Preparing) {
            $order->moveTo(OrderStatus::Ready);
        }

        return back();
    }

    /** @return array<string, mixed> */
    private function ticket(Order $order): array
    {
        /** @var Collection<int, OrderItem> $items */
        $items = $order->items;
        $notes = $items->pluck('note')->filter()->values();

        return [
            'number' => $order->number,
            'type' => $order->fulfilment === Fulfilment::Delivery ? 'Delivery' : 'Pickup',
            'customer' => str($order->contact_name)->before(' ')->value(),
            'prepMinutes' => $order->prep_minutes ?? (int) ($items->map(fn (OrderItem $i) => $i->dish?->prep_minutes)->filter()->max() ?? self::DEFAULT_PREP_MINUTES),
            'items' => $items->map(fn (OrderItem $i) => [
                'qty' => $i->quantity,
                'name' => $i->name,
                'mods' => collect($i->choices)->pluck('name')->values()->all(),
                'note' => $i->note,
            ])->all(),
            // Allergies come in through the dish's special instructions.
            'allergy' => $notes->first(fn (string $n) => preg_match('/allerg|celiac|coeliac|anaphyla|epipen/i', $n) === 1),
        ];
    }
}
