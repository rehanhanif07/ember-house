<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A time window the team changed for one day: a different order limit, or paused.
 *
 * @property string $date Y-m-d, restaurant time
 * @property int $minutes start of the window, in minutes after midnight
 * @property int|null $order_limit null uses the usual limit
 * @property bool $is_paused
 */
#[Fillable(['date', 'minutes', 'order_limit', 'is_paused'])]
class OrderWindow extends Model
{
    protected function casts(): array
    {
        return ['minutes' => 'integer', 'order_limit' => 'integer', 'is_paused' => 'boolean'];
    }
}
