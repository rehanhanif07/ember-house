<?php

namespace App\Filament\Pages;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Orders\CancelOrder;
use App\Refunds\RefundException;
use App\Refunds\RefundOrder;
use App\Support\Money;
use BackedEnum;
use Closure;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\WithPagination;
use RuntimeException;

/** Look up orders, move or cancel them, and give money back. */
class Orders extends Page
{
    use WithPagination;

    public const FILTERS = ['all' => 'All', 'open' => 'Open', 'review' => 'Needs review', 'refunded' => 'Refunded'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Orders & refunds';

    protected static ?string $title = 'Orders & refunds';

    protected static ?string $slug = 'orders';

    protected ?string $subheading = 'Look up orders and resolve problems';

    protected string $view = 'filament.pages.orders';

    public string $search = '';

    public string $filter = 'all';

    public ?int $selected = null;

    /** @var array<string, int|string> part key → how many to refund */
    public array $selection = [];

    public string $reason = 'Missing item';

    /** refund, cancel or nothing */
    public string $asking = '';

    /** The refund amount shown when confirming. */
    public ?string $confirming = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Order::class) ?? false;
    }

    /** canAccess only runs when the page opens; this covers every click after that. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /** Changing what's refunded always means confirming again. */
    public function updatedSelection(): void
    {
        $this->stopAsking();
    }

    public function pickFilter(string $filter): void
    {
        $this->filter = array_key_exists($filter, self::FILTERS) ? $filter : 'all';
        $this->resetPage();
    }

    public function open(int $id): void
    {
        $this->close();
        $this->selected = $this->orders()->findOrFail($id)->id;
    }

    public function close(): void
    {
        $this->reset('selected', 'selection', 'reason', 'asking', 'confirming');
    }

    public function stopAsking(): void
    {
        $this->reset('asking', 'confirming');
    }

    public function togglePart(string $key): void
    {
        $part = app(RefundOrder::class)->parts($this->order())->get($key);

        if ((int) ($this->selection[$key] ?? 0) > 0 || ! $part) {
            unset($this->selection[$key]);
        } else {
            $this->selection[$key] = $part['quantity'];
        }

        $this->stopAsking();
    }

    public function selectAll(RefundOrder $refunds): void
    {
        $this->selection = $refunds->parts($this->order())->map(fn (array $part) => $part['quantity'])->all();
        $this->stopAsking();
    }

    public function askRefund(RefundOrder $refunds): void
    {
        $this->authorizeRefund();
        $this->attempt(function () use ($refunds) {
            $amount = $refunds->quote($this->order(), $this->chosen())['amount'];

            if ($amount > 0) {
                $this->confirming = number_format($amount, 2, '.', '');
                $this->asking = 'refund';
            }
        });
    }

    public function refund(RefundOrder $refunds): void
    {
        $this->authorizeRefund();
        abort_unless($this->asking === 'refund' && $this->confirming !== null && in_array($this->reason, RefundOrder::REASONS, true), 422);

        $order = $this->order();
        $amount = (float) $this->confirming;
        $chosen = $this->chosen();
        $this->reset('selection', 'asking', 'confirming');

        $this->attempt(
            fn () => $refunds->handle($order, $chosen, $this->reason, auth()->user(), $amount),
            'Refunded '.Money::format($amount)." for {$order->number}",
        );
    }

    /** A refund Stripe never answered about. */
    public function checkAgain(int $id, RefundOrder $refunds): void
    {
        $this->authorizeRefund();
        $refund = $this->order()->refunds()->findOrFail($id);
        $this->attempt(fn () => $refunds->retry($refund), 'The refund went through');
    }

    /** The customer's report needs no refund. */
    public function dismissProblem(): void
    {
        $this->authorizeRefund();
        $this->order()->problems()->update(['handled_at' => now()]);
        Notification::make()->title('Marked as dealt with')->success()->send();
    }

    public function advance(string $from): void
    {
        $order = $this->order();
        Gate::authorize('update', $order);

        // Someone on the orders board may have moved it already.
        if ($order->status->value === $from && $order->nextStatus()) {
            $order->moveTo($order->nextStatus());
        }
    }

    public function askCancel(): void
    {
        $this->asking = 'cancel';
    }

    public function cancel(CancelOrder $cancel): void
    {
        $order = $this->order();
        Gate::authorize('cancel', $order);
        $this->stopAsking();

        if ($this->canCancel($order)) {
            $this->attempt(fn () => $cancel->handle($order, Order::CANCELLED_BY_TEAM), "{$order->number} is cancelled");
        }
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $search = trim($this->search);
        $like = '%'.addcslashes($search, '%_\\').'%';

        $rows = $this->filtered($this->orders(), $this->filter)
            ->with('refunds')
            ->withCount(['problems as problem_count'])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any
                ->where('number', 'ilike', $like)->orWhere('contact_name', 'ilike', $like)->orWhere('contact_phone', 'ilike', $like)))
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->paginate(25);

        return [
            'rows' => $rows->through(fn (Order $o) => [
                'id' => $o->id,
                'number' => $o->number,
                'when' => $this->when($o->placed_at),
                'customer' => $o->contact_name,
                'type' => $o->fulfilment->label(),
                'total' => Money::format((float) $o->total),
                'status' => $this->status($o, $o->problem_count > 0),
            ]),
            'reviewCount' => $this->filtered($this->orders(), 'review')->count(),
            'order' => $this->details(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function details(): ?array
    {
        $order = $this->selected ? $this->orders()->with(['items', 'refunds.refundedBy', 'problems'])->find($this->selected) : null;

        if (! $order) {
            return null;
        }

        $refunds = app(RefundOrder::class);
        $money = fn (float|string $amount) => Money::format((float) $amount);
        $canRefund = Gate::allows('refund', $order);
        $remaining = $refunds->remaining($order);
        $cash = $order->payment_method === PaymentMethod::Cash;

        try {
            $chosen = $refunds->quote($order, $this->chosen())['amount'];
        } catch (RefundException) {
            $chosen = 0.0;
        }

        return [
            'number' => $order->number,
            'status' => $this->status($order, $order->problems->isNotEmpty()),
            'summary' => collect([$order->contact_name, $order->contact_phone, $order->fulfilment->label(), $this->when($order->placed_at), $order->payment_method->label($order->fulfilment)])->filter()->join(' · '),
            'due' => $order->scheduled_for ? 'Scheduled for '.$this->when($order->scheduled_for) : null,
            'address' => $order->fulfilment === Fulfilment::Delivery ? collect($order->address)->filter()->join(', ') : null,
            'cancelReason' => $order->rejection_reason,
            'problems' => $order->problems->pluck('message'),
            'items' => $order->items->map(fn (OrderItem $i) => ['name' => "{$i->quantity}× {$i->name}", 'detail' => collect([$i->choiceSummary(), $i->note ? "Note: {$i->note}" : null])->filter()->join(' · '), 'price' => $money($i->line_total)]),
            'discounts' => (float) $order->discount + (float) $order->reward_value > 0 ? '−'.$money((float) $order->discount + (float) $order->reward_value) : null,
            'fees' => $money((float) $order->delivery_fee + (float) $order->service_fee + ($order->tax_included ? 0 : (float) $order->tax) + (float) $order->tip),
            'totalLabel' => $order->payment_status !== PaymentStatus::Unpaid || ($cash && $order->status === OrderStatus::Completed) ? 'Total paid' : 'Total',
            'total' => $money($order->total),
            'refunded' => $refunds->refunded($order) > 0 ? '−'.$money($refunds->refunded($order)) : null,
            'history' => $order->refunds->map(fn (OrderRefund $r) => [
                'id' => $r->id,
                'text' => "{$money($r->amount)} · {$r->reason} · {$r->summary()}",
                'meta' => $this->when($r->created_at).($r->refundedBy ? ' · '.str($r->refundedBy->name)->before(' ') : ''),
                'status' => $r->status,
            ]),
            'parts' => $canRefund && $remaining > 0 ? $refunds->parts($order)->values() : collect(),
            'amount' => $chosen > 0 ? $money($chosen) : null,
            'cash' => $cash,
            'note' => match (true) {
                ! $canRefund => null,
                $remaining > 0 => null,
                $order->payment_status === PaymentStatus::Refunded || $refunds->refunded($order) > 0 => 'This order has been fully refunded.',
                $cash && $order->status !== OrderStatus::Cancelled => 'Cash orders can be refunded once they’re finished and paid for.',
                default => 'Nothing was paid for this order, so there’s nothing to refund.',
            },
            'from' => $order->status->value,
            'next' => Gate::allows('update', $order) ? match ($order->nextStatus()) {
                OrderStatus::Preparing => 'Start preparing',
                OrderStatus::Ready => 'Mark ready',
                // Sending a delivery out needs a rider, which the orders board asks for.
                OrderStatus::Completed => $order->fulfilment === Fulfilment::Delivery ? 'Delivered' : 'Collected',
                default => null,
            } : null,
            'canCancel' => $this->canCancel($order) && Gate::allows('cancel', $order),
        ];
    }

    /** @return array{label: string, tone: string} */
    private function status(Order $order, bool $hasProblem): array
    {
        $refunded = $order->refunds->where('status', '!=', OrderRefund::FAILED)->isNotEmpty();

        return match (true) {
            $order->refunds->contains('status', OrderRefund::PENDING) => ['label' => 'Check refund', 'tone' => 'bad'],
            $hasProblem => ['label' => 'Needs review', 'tone' => 'bad'],
            $order->status === OrderStatus::Cancelled => ['label' => $order->payment_status === PaymentStatus::Refunded ? 'Cancelled, refunded' : 'Cancelled', 'tone' => 'plain'],
            $order->payment_status === PaymentStatus::Refunded => ['label' => 'Refunded', 'tone' => 'plain'],
            $refunded => ['label' => 'Partly refunded', 'tone' => 'warn'],
            $order->status === OrderStatus::Completed => ['label' => 'Completed', 'tone' => 'good'],
            default => ['label' => $order->status->label(), 'tone' => 'warn'],
        };
    }

    /** @return Builder<Order> */
    private function orders(): Builder
    {
        return Order::query()->where('status', '!=', OrderStatus::AwaitingPayment->value);
    }

    /** @param  Builder<Order>  $query */
    private function filtered(Builder $query, string $filter): Builder
    {
        return match ($filter) {
            'open' => $query->whereNotIn('status', [OrderStatus::Completed->value, OrderStatus::Cancelled->value]),
            'review' => $query->where(fn (Builder $any) => $any->whereHas('problems')->orWhereHas('refunds', fn (Builder $r) => $r->where('status', OrderRefund::PENDING))),
            'refunded' => $query->where(fn (Builder $any) => $any->where('payment_status', PaymentStatus::Refunded->value)->orWhereHas('refunds', fn (Builder $r) => $r->where('status', '!=', OrderRefund::FAILED))),
            default => $query,
        };
    }

    private function order(): Order
    {
        return $this->orders()->findOrFail($this->selected);
    }

    private function canCancel(Order $order): bool
    {
        return in_array($order->status, [OrderStatus::Received, OrderStatus::Preparing], true);
    }

    private function authorizeRefund(): void
    {
        Gate::authorize('refund', $this->order());
    }

    /** @return array<string, int> */
    private function chosen(): array
    {
        return array_filter(array_map('intval', $this->selection), fn (int $quantity) => $quantity > 0);
    }

    private function when(mixed $moment): ?string
    {
        if (! $moment) {
            return null;
        }

        $at = $moment->setTimezone(config('ember.timezone'));
        $now = now(config('ember.timezone'));

        return match (true) {
            $at->isSameDay($now) => 'Today',
            $at->isSameDay($now->subDay()) => 'Yesterday',
            default => $at->format($at->isSameYear($now) ? 'M j' : 'M j, Y'),
        }.' '.$at->format('g:i a');
    }

    private function attempt(Closure $change, ?string $done = null): void
    {
        try {
            $change();

            if ($done) {
                Notification::make()->title($done)->success()->send();
            }
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
        }
    }
}
