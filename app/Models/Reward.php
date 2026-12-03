<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Something customers can spend points on. It takes its value off the food on an order.
 *
 * @property int $id
 * @property int $points
 * @property string $name
 * @property string $value
 */
#[Fillable(['points', 'name', 'value'])]
class Reward extends Model
{
    protected function casts(): array
    {
        return ['points' => 'integer', 'value' => 'decimal:2'];
    }
}
