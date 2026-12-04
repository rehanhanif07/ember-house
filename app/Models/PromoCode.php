<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PromoType;
use App\Support\Money;
use Carbon\CarbonInterface;
use Database\Factories\PromoCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
 * @property bool $is_active
 */
#[Fillable(['code', 'description', 'type', 'value', 'min_subtotal', 'starts_at', 'ends_at', 'max_uses', 'max_uses_per_customer', 'is_active'])]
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
        return $this->orders()
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::AwaitingPayment->value])
            ->when($user, fn ($query) => $query->where('user_id', $user->id))
            ->count();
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

        return null;
    }

    public function discountOn(float $subtotal): float
    {
        $discount = $this->type === PromoType::Percent
            ? $subtotal * (float) $this->value / 100
            : (float) $this->value;

        return round(min($discount, $subtotal), 2);
    }

    /** "10% off" or "$5.00 off" */
    public function summary(): string
    {
        return $this->type === PromoType::Percent
            ? rtrim(rtrim(number_format((float) $this->value, 2), '0'), '.').'% off'
            : Money::format((float) $this->value).' off';
    }
}
