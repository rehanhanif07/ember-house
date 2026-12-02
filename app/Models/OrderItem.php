<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A dish as it was ordered. Name, price and choices are copied so later menu edits don't change past orders.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $dish_id
 * @property string $name
 * @property string $unit_price
 * @property int $quantity
 * @property array<int, array{id?: int, group: string, name: string, price: float}> $choices
 * @property string|null $note
 * @property string $line_total
 */
#[Fillable(['dish_id', 'name', 'unit_price', 'quantity', 'choices', 'note', 'line_total'])]
class OrderItem extends Model
{
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
            'quantity' => 'integer',
            'choices' => 'array',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Dish, $this> */
    public function dish(): BelongsTo
    {
        return $this->belongsTo(Dish::class);
    }

    /** "Double patty · Extra cheddar · No onion" */
    public function choiceSummary(): string
    {
        return collect($this->choices)->pluck('name')->join(' · ');
    }
}
