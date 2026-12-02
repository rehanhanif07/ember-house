<?php

namespace App\Models;

use App\Enums\Fulfilment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $number
 * @property int $user_id
 * @property OrderStatus $status
 * @property Fulfilment $fulfilment
 * @property Carbon|null $scheduled_for
 * @property string $contact_name
 * @property string $contact_phone
 * @property string $contact_email
 * @property bool $sms_updates
 * @property array{line1: string, line2: string|null, city: string, postcode: string}|null $address
 * @property string|null $rider_note
 * @property PaymentMethod $payment_method
 * @property PaymentStatus $payment_status
 * @property string|null $stripe_payment_intent
 * @property int|null $promo_code_id
 * @property string|null $promo_code
 * @property string $subtotal
 * @property string $discount
 * @property string $delivery_fee
 * @property string $service_fee
 * @property string $tax
 * @property int $tip_percent
 * @property string $tip
 * @property string $total
 * @property Carbon|null $placed_at
 * @property Carbon|null $preparing_at
 * @property Carbon|null $ready_at
 * @property Carbon|null $out_for_delivery_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $cancelled_at
 * @property int|null $rating
 * @property int|null $prep_minutes
 * @property int|null $rider_id
 * @property string|null $rejection_reason
 */
#[Fillable([
    'user_id', 'status', 'fulfilment', 'scheduled_for', 'contact_name', 'contact_phone', 'contact_email', 'sms_updates',
    'address', 'rider_note', 'payment_method', 'payment_status', 'stripe_payment_intent', 'promo_code_id', 'promo_code',
    'subtotal', 'discount', 'delivery_fee', 'service_fee', 'tax', 'tip_percent', 'tip', 'total', 'placed_at',
    'preparing_at', 'ready_at', 'out_for_delivery_at', 'completed_at', 'cancelled_at', 'rating', 'prep_minutes', 'rider_id', 'rejection_reason',
])]
class Order extends Model
{
    protected static function booted(): void
    {
        // Short, friendly number customers can read out over the phone.
        static::created(function (Order $order) {
            $order->forceFill(['number' => 'EH-'.(10000 + $order->id)])->saveQuietly();
        });
    }

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'fulfilment' => Fulfilment::class,
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'scheduled_for' => 'datetime',
            'placed_at' => 'datetime',
            'preparing_at' => 'datetime',
            'ready_at' => 'datetime',
            'out_for_delivery_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'rating' => 'integer',
            'prep_minutes' => 'integer',
            'address' => 'array',
            'sms_updates' => 'boolean',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'service_fee' => 'decimal:2',
            'tax' => 'decimal:2',
            'tip' => 'decimal:2',
            'total' => 'decimal:2',
            'tip_percent' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The rider taking a delivery order. */
    /** @return BelongsTo<User, $this> */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return BelongsTo<PromoCode, $this> */
    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    /**
     * The next step the team can move this order to, or null when it's finished.
     * Pickup orders skip "On the way".
     */
    public function nextStatus(): ?OrderStatus
    {
        return match ($this->status) {
            OrderStatus::Received => OrderStatus::Preparing,
            OrderStatus::Preparing => OrderStatus::Ready,
            OrderStatus::Ready => $this->fulfilment === Fulfilment::Delivery ? OrderStatus::OutForDelivery : OrderStatus::Completed,
            OrderStatus::OutForDelivery => OrderStatus::Completed,
            default => null,
        };
    }

    /** Move the order on and note when it happened, for the customer's tracking timeline. */
    public function moveTo(OrderStatus $status): void
    {
        $column = match ($status) {
            OrderStatus::Preparing => 'preparing_at',
            OrderStatus::Ready => 'ready_at',
            OrderStatus::OutForDelivery => 'out_for_delivery_at',
            OrderStatus::Completed => 'completed_at',
            OrderStatus::Cancelled => 'cancelled_at',
            default => null,
        };

        $this->status = $status;

        if ($column && $this->{$column} === null) {
            $this->{$column} = now();
        }

        $this->save();
    }

    /** Card payment went through: the kitchen can see the order now. Safe to call twice. */
    public function markPaid(): void
    {
        if ($this->payment_status === PaymentStatus::Paid) {
            return;
        }

        $this->forceFill([
            'payment_status' => PaymentStatus::Paid,
            'status' => $this->status === OrderStatus::AwaitingPayment ? OrderStatus::Received : $this->status,
            'placed_at' => $this->placed_at ?? now(),
        ])->save();
    }

    public function itemCount(): int
    {
        return (int) $this->items->sum('quantity');
    }
}
