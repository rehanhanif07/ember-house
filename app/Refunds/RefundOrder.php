<?php

namespace App\Refunds;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Loyalty\EmberClub;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Models\User;
use App\Notifications\OrderRefunded;
use App\Support\Payments;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Stripe\Exception\CardException;
use Stripe\Exception\InvalidRequestException;
use Stripe\Refund;
use Throwable;

/**
 * Gives money back for all or part of an order. Cards go through Stripe. Cash is handed
 * back by the team and recorded here. An order can never be refunded more than was paid.
 */
class RefundOrder
{
    public const REASONS = ['Missing item', 'Wrong item', 'Quality issue', 'Late delivery', 'Customer cancelled'];

    public function __construct(private StripeRefunds $stripe, private EmberClub $club) {}

    /** What can still be given back. Cash only counts once the order is finished and paid for. */
    public function remaining(Order $order): float
    {
        $paid = match (true) {
            $order->payment_status === PaymentStatus::Refunded => 0.0,
            $order->payment_method === PaymentMethod::Card => $order->payment_status === PaymentStatus::Paid ? (float) $order->total : 0.0,
            default => $order->status === OrderStatus::Completed ? (float) $order->total : 0.0,
        };

        return max(0, round($paid - $this->refunded($order), 2));
    }

    public function refunded(Order $order): float
    {
        return round((float) $this->counted($order)->sum('amount'), 2);
    }

    /**
     * The parts that haven't been refunded. A dish's amount is what was really paid for it:
     * its share of any promo or reward comes off, and its share of the tax goes on.
     *
     * @return Collection<string, array{key: string, label: string, quantity: int, amount: float, food: float}>
     */
    public function parts(Order $order): Collection
    {
        $used = $this->counted($order)->flatMap(fn (OrderRefund $r) => $r->lines)->groupBy('key')->map(fn (Collection $lines) => (int) $lines->sum('quantity'));
        $subtotal = (float) $order->subtotal;
        $food = max(0, $subtotal - (float) $order->discount - (float) $order->reward_value);

        return $order->items
            ->map(function (OrderItem $item) use ($used, $subtotal, $food, $order) {
                $left = $item->quantity - $used->get("item-{$item->id}", 0);
                $share = $subtotal > 0 ? (float) $item->line_total / $subtotal * $left / max(1, $item->quantity) : 0;

                return ['key' => "item-{$item->id}", 'label' => $item->name, 'quantity' => $left, 'amount' => ($food + ($order->tax_included ? 0 : (float) $order->tax)) * $share, 'food' => $food * $share];
            })
            ->concat(collect(['delivery_fee' => 'Delivery fee', 'service_fee' => 'Service fee', 'tip' => 'Rider tip'])
                ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, 'quantity' => (float) $order->{$key} > 0 ? 1 - $used->get($key, 0) : 0, 'amount' => (float) $order->{$key}, 'food' => 0.0])
                ->values())
            ->filter(fn (array $part) => $part['quantity'] > 0)
            ->keyBy('key');
    }

    /**
     * @param  array<string, int>  $selection  part key → how many
     * @return array{amount: float, food: float, lines: array<int, array{key: string, label: string, quantity: int}>}
     */
    public function quote(Order $order, array $selection): array
    {
        $parts = $this->parts($order);
        $chosen = collect($selection)->filter(fn (int $quantity) => $quantity > 0);

        foreach ($chosen as $key => $quantity) {
            if ($quantity > ($parts->get($key)['quantity'] ?? 0)) {
                throw new RefundException('Some of that has already been refunded. Check the order and try again.');
            }
        }

        $remaining = $this->remaining($order);
        $everything = $parts->isNotEmpty() && $parts->every(fn (array $part, string $key) => $chosen->get($key) === $part['quantity']);
        $sum = fn (string $field) => $chosen->map(fn (int $quantity, string $key) => $parts[$key][$field] * $quantity / $parts[$key]['quantity'])->sum();

        return [
            // All of it is exactly what's left, so cents can't go missing in the rounding.
            'amount' => $everything ? $remaining : min($remaining, round($sum('amount'), 2)),
            'food' => round($sum('food'), 2),
            'lines' => $chosen->map(fn (int $quantity, string $key) => ['key' => $key, 'label' => $parts[$key]['label'], 'quantity' => $quantity])->values()->all(),
        ];
    }

    /**
     * @param  array<string, int>  $selection
     * @param  float|null  $expected  the amount the person confirmed; refused if it has changed since
     *
     * @throws RefundException
     */
    public function handle(Order $order, array $selection, string $reason, ?User $by, ?float $expected = null, bool $email = true): OrderRefund
    {
        if ($order->payment_method === PaymentMethod::Card && (! Payments::cardEnabled() || ! $order->stripe_payment_intent)) {
            throw new RefundException('This card payment can’t be refunded from here because Stripe isn’t connected. Refund it in Stripe.');
        }

        // Saved before Stripe is asked, with the order locked, so two people can't refund the same thing.
        $refund = DB::transaction(function () use ($order, $selection, $reason, $by, $expected) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $quote = $this->quote($locked, $selection);

            if ($quote['amount'] <= 0) {
                throw new RefundException('There’s nothing to refund for that.');
            }

            if ($expected !== null && round($expected, 2) !== $quote['amount']) {
                throw new RefundException('The order changed while you were looking at it. Check the amount and try again.');
            }

            return $locked->refunds()->create([
                'refunded_by' => $by?->id,
                'amount' => $quote['amount'],
                'food_amount' => $quote['food'],
                'lines' => $quote['lines'],
                'reason' => $reason,
                'method' => $locked->payment_method,
                'status' => OrderRefund::PENDING,
            ]);
        });

        $refund->method === PaymentMethod::Card ? $this->send($refund, email: $email) : $this->finish($refund, null, $email);

        return $refund;
    }

    /** Everything that's left, for a cancelled order. */
    public function rest(Order $order, string $reason, ?User $by, bool $email = true): ?OrderRefund
    {
        return $this->remaining($order) > 0
            ? $this->handle($order, $this->parts($order)->map(fn (array $part) => $part['quantity'])->all(), $reason, $by, email: $email)
            : null;
    }

    /** Ask Stripe again about a refund we never got an answer for. */
    public function retry(OrderRefund $refund): void
    {
        if ($refund->status !== OrderRefund::PENDING || $refund->method !== PaymentMethod::Card) {
            throw new RefundException('That refund is already settled.');
        }

        $this->send($refund, again: true);
    }

    private function send(OrderRefund $refund, bool $again = false, bool $email = true): void
    {
        try {
            $made = ($again ? $this->stripe->find($refund) : null) ?? $this->stripe->create($refund);
        } catch (CardException|InvalidRequestException $e) {
            // A clear no: nothing was sent back.
            report($e);
            $refund->update(['status' => OrderRefund::FAILED]);

            throw new RefundException('Stripe refused this refund: '.$e->getMessage(), previous: $e);
        } catch (Throwable $e) {
            report($e);

            throw new RefundException('Stripe didn’t answer, so we don’t know if the refund went through. Press “Check again” on this order in a minute.', previous: $e);
        }

        if (in_array($made->status, [Refund::STATUS_FAILED, Refund::STATUS_CANCELED], true)) {
            $refund->update(['status' => OrderRefund::FAILED, 'stripe_refund_id' => $made->id]);

            throw new RefundException('The refund failed at the customer’s bank. Nothing was sent back.');
        }

        $this->finish($refund, $made->id, $email);
    }

    private function finish(OrderRefund $refund, ?string $stripeId, bool $email): void
    {
        $finished = OrderRefund::query()->whereKey($refund->id)->where('status', OrderRefund::PENDING)
            ->update(['status' => OrderRefund::DONE, 'stripe_refund_id' => $stripeId]) === 1;

        if (! $finished) {
            return;
        }

        $refund->refresh();
        $order = $refund->order()->firstOrFail();

        if ($this->remaining($order) <= 0) {
            $order->forceFill(['payment_status' => PaymentStatus::Refunded])->save();
        }

        // The money is settled. Nothing below may make it look as if it failed.
        rescue(fn () => $this->club->orderRefunded($order, $refund));
        rescue(fn () => $order->problems()->update(['handled_at' => now()]));
        rescue(fn () => $email && $order->user->email ? $order->user->notify(new OrderRefunded($refund)) : null);
    }

    /** @return Collection<int, OrderRefund> */
    private function counted(Order $order): Collection
    {
        return $order->refunds()->where('status', '!=', OrderRefund::FAILED)->get();
    }
}
