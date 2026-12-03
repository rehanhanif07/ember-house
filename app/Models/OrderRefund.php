<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money given back on an order. A pending one was sent to Stripe without a clear
 * answer, and counts as refunded until we know.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $refunded_by
 * @property string $amount
 * @property string $food_amount
 * @property array<int, array{key: string, label: string, quantity: int}> $lines
 * @property string $reason
 * @property PaymentMethod $method
 * @property string $status pending, done or failed
 * @property string|null $stripe_refund_id
 * @property Carbon $created_at
 * @property-read Order $order
 */
#[Fillable(['refunded_by', 'amount', 'food_amount', 'lines', 'reason', 'method', 'status', 'stripe_refund_id'])]
class OrderRefund extends Model
{
    public const PENDING = 'pending';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'food_amount' => 'decimal:2', 'lines' => 'array', 'method' => PaymentMethod::class];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    public function summary(): string
    {
        return collect($this->lines)->map(fn (array $l) => ($l['quantity'] > 1 ? "{$l['quantity']}× " : '').$l['label'])->join(', ');
    }
}
