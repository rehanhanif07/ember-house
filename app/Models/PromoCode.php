<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PromoType;
use App\Support\Money;
use Carbon\CarbonInterface;
use Database\Factories\PromoCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string|null $description
 * @property PromoType $type
 * @property string $value
 * @property string|null $min_subtotal
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property int|null $max_uses
 * @property int|null $max_uses_per_customer
 * @property bool $first_order_only
 * @property bool $is_active
 */
#[Fillable(['code', 'description', 'type', 'value', 'min_subtotal', 'starts_at', 'ends_at', 'max_uses', 'max_uses_per_customer', 'first_order_only', 'is_active'])]
class PromoCode extends Model
{
    /** @use HasFactory<PromoCodeFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (PromoCode $promo) {
            $promo->code = strtoupper(trim($promo->code));
        });
    }

    protected function casts(): array
    {
        return [
            'type' => PromoType::class,
            'value' => 'decimal:2',
            'min_subtotal' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'max_uses' => 'integer',
            'max_uses_per_customer' => 'integer',
            'first_order_only' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public static function findByCode(string $code): ?self
    {
        return static::query()->where('code', strtoupper(trim($code)))->first();
    }

    /** Placed orders that count as a use (cancelled and unpaid card orders don't). */
    public function uses(?User $user = null): int
    {
        // Counted with the list (withUses), so a page of codes isn't one query per code.
        if (! $user && $this->uses_count !== null) {
            return (int) $this->uses_count;
        }

        return $this->orders()
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::AwaitingPayment->value])
            ->when($user, fn ($query) => $query->where('user_id', $user->id))
            ->count();
    }

    /**
     * Adds uses_count, the same count as uses(), in the same query.
     *
     * @param  Builder<PromoCode>  $query
     */
    public function scopeWithUses(Builder $query): void
    {
        $query->withCount(['orders as uses_count' => fn (Builder $orders) => $orders
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::AwaitingPayment->value])]);
    }

    /** Why this code can't be used right now, or null when it can. */
    public function problemFor(User $user, float $subtotal, CarbonInterface $now): ?string
    {
        if (! $this->is_active || ($this->starts_at && $now->lt($this->starts_at))) {
            return 'That code isn’t active.';
        }

        if ($this->ends_at && $now->gt($this->ends_at)) {
            return 'That code has expired.';
        }

        if ($this->min_subtotal !== null && $subtotal < (float) $this->min_subtotal) {
            return 'Spend '.Money::format((float) $this->min_subtotal).' or more to use this code.';
        }

        if ($this->max_uses !== null && $this->uses() >= $this->max_uses) {
            return 'That code has been fully used.';
        }

        if ($this->max_uses_per_customer !== null && $this->uses($user) >= $this->max_uses_per_customer) {
            return 'You’ve already used this code.';
        }

        if ($this->first_order_only && $user->orders()->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::AwaitingPayment->value])->exists()) {
            return 'This code is for your first order only.';
        }

        return null;
    }

    /** Off the food. Free delivery codes take off the delivery fee instead, in the checkout. */
    public function discountOn(float $subtotal): float
    {
        $discount = match ($this->type) {
            PromoType::Percent => $subtotal * (float) $this->value / 100,
            PromoType::Fixed => (float) $this->value,
            PromoType::FreeDelivery => 0.0,
        };

        return round(min($discount, $subtotal), 2);
    }

    /** "10% off", "$5.00 off" or "Free delivery" */
    public function summary(): string
    {
        return match ($this->type) {
            PromoType::Percent => rtrim(rtrim(number_format((float) $this->value, 2), '0'), '.').'% off',
            PromoType::Fixed => Money::format((float) $this->value).' off',
            PromoType::FreeDelivery => 'Free delivery',
        };
    }
}
