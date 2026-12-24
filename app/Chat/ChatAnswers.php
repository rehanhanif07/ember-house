<?php

namespace App\Chat;

use App\Checkout\Reorder;
use App\Enums\Allergen;
use App\Enums\OrderStatus;
use App\Geo\DeliveryArea;
use App\Models\Address;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Operations\Operations;
use App\Reservations\BookingRules;
use App\Reservations\TableAvailability;
use App\Support\MenuCatalog;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * What the chat assistant can look up. Each answer comes from the same code the website uses,
 * so the chat can't drift from the real menu, hours or delivery area. Phase 2 gives these same
 * methods to the AI as tools.
 */
class ChatAnswers
{
    public function __construct(
        private Operations $operations,
        private DeliveryArea $area,
        private MenuCatalog $catalog,
        private TableAvailability $tables,
        private BookingRules $booking,
        private Reorder $reorder,
    ) {}

    /** @return array{status: array{open: bool, label: string}, firstName: string|null, phone: string} */
    public function start(?User $user): array
    {
        return [
            'status' => $this->operations->status(),
            'firstName' => $user ? (string) str($user->name)->before(' ') : null,
            'phone' => (string) config('ember.phone'),
        ];
    }

    /** @return array{status: array{open: bool, label: string}, hours: array<int, string>} */
    public function hours(): array
    {
        return ['status' => $this->operations->status(), 'hours' => $this->operations->hours()];
    }

    /**
     * Whether we deliver to a postcode, and what it costs. Only the postcode is known here, so the
     * full address is checked again at checkout.
     *
     * @return array{delivers: bool, message: string}
     */
    public function delivery(string $postcode): array
    {
        $postcode = strtoupper(trim(preg_replace('/\s+/', ' ', $postcode) ?? ''));
        $check = $this->area->check(new Address(['line1' => '', 'city' => '', 'postcode' => $postcode]));

        if ($check['problem']) {
            return ['delivers' => false, 'message' => $check['problem']];
        }

        $fee = $check['fee'] ?? (float) $this->operations->get('delivery_fee');
        $freeOver = (float) $this->operations->get('free_over');
        $cost = $fee > 0 ? 'Delivery is '.Money::format($fee) : 'Delivery is free';
        $free = $fee > 0 && $freeOver > 0 ? ', or free on orders over '.Money::format($freeOver) : '';
        $unsure = $this->operations->bands() !== [] && $this->operations->pin() && ! $check['spot']
            ? ' We’ll confirm with your full address at checkout.'
            : '';

        return [
            'delivers' => true,
            'message' => "Good news: we deliver to {$postcode}. {$cost}{$free}.{$unsure}",
        ];
    }

    /**
     * The customer menu (as on the menu page) plus the allergen names, for browsing and ordering.
     *
     * @return array<string, mixed>
     */
    public function menu(?User $user): array
    {
        return [...$this->catalog->forCustomer($user), 'allergens' => array_values(Allergen::options())];
    }

    /**
     * The customer's own recent orders, newest first, and lines to order the last finished one again.
     *
     * @return array{orders: array<int, array<string, mixed>>, reorder: array{number: string, lines: array<int, array<string, mixed>>}|null}
     */
    public function orders(User $user): array
    {
        $tz = config('ember.timezone');
        $orders = $user->orders()
            ->where('status', '!=', OrderStatus::AwaitingPayment->value)
            ->with('items')
            ->latest('placed_at')
            ->limit(5)
            ->get();

        $last = $orders->first(fn (Order $o) => $o->status === OrderStatus::Completed);
        $lines = $last ? $this->reorder->lines($last, $this->reorder->dishesFor($orders->where('id', $last->id))) : null;

        return [
            'orders' => $orders->map(fn (Order $o) => [
                'number' => $o->number,
                'statusLabel' => $o->status->label(),
                'live' => ! in_array($o->status, [OrderStatus::Completed, OrderStatus::Cancelled], true),
                'when' => ($o->scheduled_for ?? $o->placed_at ?? $o->created_at)?->setTimezone($tz)->format('D j M · g:i a'),
                'summary' => $o->items->map(fn (OrderItem $i) => $i->quantity.' × '.$i->name)->join(', '),
                'total' => (float) $o->total,
                'url' => route('orders.show', $o),
            ])->values()->all(),
            'reorder' => $last && $lines ? ['number' => $last->number, 'lines' => $lines] : null,
        ];
    }

    /**
     * Free table times for a party on a date. With no date yet, the dates that can be booked.
     *
     * @return array<string, mixed>
     */
    public function booking(?int $party, ?string $date): array
    {
        $tz = config('ember.timezone');
        $dates = collect($this->tables->bookableDates())->take(7)->values()->map(fn (string $d, int $i) => [
            'date' => $d,
            'label' => match ($i) {
                0 => 'Today',
                1 => 'Tomorrow',
                default => CarbonImmutable::createFromFormat('Y-m-d', $d, $tz)->format('D j M'),
            },
        ])->all();

        $result = [
            'online' => (bool) $this->booking->get('online'),
            'maxParty' => (int) $this->booking->get('max_party'),
            'dates' => $dates,
            'times' => [],
        ];

        if ($party && $date && in_array($date, array_column($dates, 'date'), true)) {
            $result['times'] = collect($this->tables->day($date, $party))
                ->flatMap(fn (array $sitting) => $sitting['slots'])
                ->filter(fn (array $slot) => $slot['available'])
                ->map(fn (array $slot) => Operations::time((int) $slot['minutes']))
                ->values()
                ->all();
        }

        return $result;
    }
}
