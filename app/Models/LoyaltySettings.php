<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The Ember Club rules. There is only ever one row.
 *
 * @property bool $is_on
 * @property float $points_per_dollar
 * @property int $welcome_points
 * @property bool $food_only
 * @property int $expiry_months 0 means never
 * @property bool $birthday_on
 * @property string $birthday_treat a key in config ember.loyalty.birthday_treats
 */
#[Fillable(['is_on', 'points_per_dollar', 'welcome_points', 'food_only', 'expiry_months', 'birthday_on', 'birthday_treat'])]
class LoyaltySettings extends Model
{
    protected $attributes = [
        'is_on' => true, 'points_per_dollar' => 1, 'welcome_points' => 50, 'food_only' => true,
        'expiry_months' => 12, 'birthday_on' => true, 'birthday_treat' => 'dessert',
    ];

    protected function casts(): array
    {
        return [
            'is_on' => 'boolean',
            'points_per_dollar' => 'float',
            'welcome_points' => 'integer',
            'food_only' => 'boolean',
            'expiry_months' => 'integer',
            'birthday_on' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return self::query()->oldest('id')->first() ?? new self;
    }

    /** @return array{name: string, value: float|null}|null null when the birthday treat is off */
    public function treat(): ?array
    {
        $treat = config("ember.loyalty.birthday_treats.{$this->birthday_treat}");

        return $this->is_on && $this->birthday_on && $treat ? self::named($treat) : null;
    }

    /**
     * A treat with its amount written in the current currency.
     *
     * @param  array{name: string, value: float|null}  $treat
     * @return array{name: string, value: float|null}
     */
    public static function named(array $treat): array
    {
        $value = (float) ($treat['value'] ?? 0);

        return [...$treat, 'name' => str_replace('{amount}', Money::format($value, floor($value) === $value ? 0 : 2), $treat['name'])];
    }
}
