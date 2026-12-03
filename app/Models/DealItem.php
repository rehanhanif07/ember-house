<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One line of a deal: a set dish, or the customer's choice from a category.
 *
 * @property int $id
 * @property int $deal_id
 * @property int|null $dish_id
 * @property int|null $category_id
 * @property int $quantity
 * @property int $position
 * @property-read Dish|null $dish
 * @property-read Category|null $category
 */
#[Fillable(['dish_id', 'category_id', 'quantity', 'position'])]
class DealItem extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'integer', 'position' => 'integer'];
    }

    /** @return BelongsTo<Dish, $this> */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Dish::class, 'deal_id');
    }

    /** Removed dishes still load, so the deal knows something is missing. */
    /** @return BelongsTo<Dish, $this> */
    public function dish(): BelongsTo
    {
        return $this->belongsTo(Dish::class)->withTrashed();
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** The choices customers make for this line, one group per item. */
    /** @return HasMany<OptionGroup, $this> */
    public function groups(): HasMany
    {
        return $this->hasMany(OptionGroup::class)->orderBy('deal_pick');
    }

    /** "2× Garlic butter naan" or "4× any drink" */
    public function label(): string
    {
        return $this->quantity.'× '.($this->dish ? $this->dish->name : 'any from '.$this->category?->name);
    }
}
