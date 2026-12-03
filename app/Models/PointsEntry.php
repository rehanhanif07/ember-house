<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One change to a customer's points. Their balance is the sum.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $order_id
 * @property string|null $kind earn, redeem, return, welcome or expire; null when the team did it
 * @property int|null $added_by
 * @property int $points
 * @property string $reason
 * @property Carbon $created_at
 */
#[Fillable(['order_id', 'kind', 'added_by', 'points', 'reason'])]
class PointsEntry extends Model
{
    protected $table = 'points_entries';

    protected function casts(): array
    {
        return ['points' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
