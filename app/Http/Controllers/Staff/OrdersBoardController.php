<?php

namespace App\Http\Controllers\Staff;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Orders\CancelOrder;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * The orders board: accept new orders with a prep time, mark them ready, send
 * deliveries out with a rider and close them off. Each step shows on the
 * customer's tracking page.
 */
class OrdersBoardController extends Controller
{
    /** Scheduled orders join "New" this long before they're due. */
    private const SCHEDULED_LEAD_MINUTES = 45;

    public const PREP_CHOICES = [15, 20, 30, 45];

    public const REJECT_REASONS = ['Kitchen too busy', 'Item sold out', 'Closing soon'];

    public function __invoke(Request $request): Response
    {
        $tz = config('ember.timezone');
        $now = CarbonImmutable::now();

        $open = Order::query()
            ->whereIn('status', [OrderStatus::Received->value, OrderStatus::Preparing->value, OrderStatus::Ready->value, OrderStatus::OutForDelivery->value])
            ->where(fn ($query) => $query->where('status', '!=', OrderStatus::Received->value)
                ->orWhereNull('scheduled_for')
                ->orWhere('scheduled_for', '<=', $now->addMinutes(self::SCHEDULED_LEAD_MINUTES)))
            ->with(['items.dish', 'rider'])
            ->get();

        $finishedToday = Order::query()
            ->where('status', OrderStatus::Completed->value)
            ->where('completed_at', '>=', $now->setTimezone($tz)->startOfDay()->utc());

        $column = fn (OrderStatus $status, string $since) => $open
            ->filter(fn (Order $o) => $o->status === $status)
            ->sortBy(fn (Order $o) => $o->{$since} ?? $o->placed_at)
            ->values()
            ->map(fn (Order $o) => $this->card($o, $tz));

        return Inertia::render('staff/orders', [
            'serverNow' => $now->toIso8601String(),
            'columns' => [
                'new' => $column(OrderStatus::Received, 'placed_at'),
                'preparing' => $column(OrderStatus::Preparing, 'preparing_at'),
                'ready' => $column(OrderStatus::Ready, 'ready_at'),
                'out' => $column(OrderStatus::OutForDelivery, 'out_for_delivery_at'),
            ],
            'riders' => $this->riders($open),
            'prepChoices' => self::PREP_CHOICES,
            'rejectReasons' => self::REJECT_REASONS,
            'today' => [
                'date' => $now->setTimezone($tz)->format('l, F j'),
                'completed' => (clone $finishedToday)->count(),
                'revenue' => (float) (clone $finishedToday)->sum('total'),
            ],
        ]);
    }

    public function accept(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['prep_minutes' => ['required', 'integer', Rule::in(self::PREP_CHOICES)]]);

        if ($order->status === OrderStatus::Received) {
            $order->prep_minutes = $data['prep_minutes'];
            $order->moveTo(OrderStatus::Preparing);
        }

        return back();
    }

    public function reject(Request $request, Order $order, CancelOrder $cancel): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', Rule::in(self::REJECT_REASONS)]]);

        if ($order->status !== OrderStatus::Received) {
            return back()->withErrors(['board' => "{$order->number} is already being cooked, so it can’t be rejected here."]);
        }

        try {
            $cancel->handle($order, $data['reason']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['board' => $e->getMessage()]);
        }

        return back();
    }

    public function ready(Order $order): RedirectResponse
    {
        if ($order->status === OrderStatus::Preparing) {
            $order->moveTo(OrderStatus::Ready);
        }

        return back();
    }

    public function assignRider(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['rider_id' => ['required', 'integer']]);
        $rider = User::role('rider')->find($data['rider_id']);

        if (! $rider || $order->status !== OrderStatus::Ready || $order->fulfilment !== Fulfilment::Delivery) {
            return back()->withErrors(['board' => 'That rider can’t take this order.']);
        }

        $order->rider_id = $rider->id;
        $order->moveTo(OrderStatus::OutForDelivery);

        return back();
    }

    /** Picked up at the counter, or delivered by the rider. */
    public function complete(Order $order): RedirectResponse
    {
        $finishable = $order->fulfilment === Fulfilment::Delivery
            ? $order->status === OrderStatus::OutForDelivery
            : $order->status === OrderStatus::Ready;

        if ($finishable) {
            $order->moveTo(OrderStatus::Completed);
        }

        return back();
    }

    /** @return array<string, mixed> */
    private function card(Order $order, string $tz): array
    {
        $notes = $order->items->pluck('note')->filter()->values();
        $allergy = $notes->first(fn (string $n) => preg_match('/allerg|celiac|coeliac|anaphyla|epipen/i', $n) === 1);
        $prep = $order->prep_minutes
            ?? (int) ($order->items->map(fn (OrderItem $i) => $i->dish?->prep_minutes)->filter()->max() ?? 20);

        return [
            'number' => $order->number,
            'fulfilment' => $order->fulfilment->value,
            'customer' => $order->contact_name,
            'phone' => $order->contact_phone,
            'scheduledFor' => $order->scheduled_for?->setTimezone($tz)->format('g:i a'),
            'placedAt' => $order->placed_at?->toIso8601String(),
            'preparingAt' => $order->preparing_at?->toIso8601String(),
            'readyAt' => $order->ready_at?->toIso8601String(),
            'outAt' => $order->out_for_delivery_at?->toIso8601String(),
            'prepMinutes' => $prep,
            'suggestedPrep' => collect(self::PREP_CHOICES)->first(fn (int $m) => $m >= $prep) ?? 45,
            'items' => $order->items->map(fn (OrderItem $i) => [
                'line' => $i->quantity.'× '.$i->name,
                'mods' => $i->choiceSummary(),
            ])->all(),
            'allergy' => $allergy,
            'note' => $notes->reject(fn (string $n) => $n === $allergy)->join(' · ') ?: ($order->rider_note ?: null),
            'address' => $order->address ? collect($order->address)->filter()->join(', ') : null,
            'total' => (float) $order->total,
            'paid' => $order->payment_status === PaymentStatus::Paid,
            'payment' => $order->payment_method->label($order->fulfilment),
            'rider' => $order->rider ? ['name' => str($order->rider->name)->before(' ')->value(), 'phone' => $order->rider->phone] : null,
        ];
    }

    /**
     * Everyone with the Rider role, and whether they're out with an order.
     *
     * @param  Collection<int, Order>  $open
     * @return array<int, array{id: int, name: string, phone: string|null, out: string|null}>
     */
    private function riders(Collection $open): array
    {
        $outWith = $open->where('status', OrderStatus::OutForDelivery)->whereNotNull('rider_id')->pluck('number', 'rider_id');

        return User::role('rider')->orderBy('name')->get()->map(fn (User $r) => [
            'id' => $r->id,
            'name' => str($r->name)->before(' ')->value(),
            'phone' => $r->phone,
            'out' => $outWith->get($r->id),
        ])->all();
    }
}
