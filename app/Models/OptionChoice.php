<?php

namespace App\Models;

use Database\Factories\OptionChoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $option_group_id
 * @property string $name
 * @property string|null $note
 * @property string $price
 * @property bool $is_default
 * @property bool $is_available
 * @property int $position
 */
#[Fillable(['option_group_id', 'name', 'note', 'price', 'is_default', 'is_available', 'position'])]
class OptionChoice extends Model
{
    /** @use HasFactory<OptionChoiceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_default' => 'boolean',
            'is_available' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<OptionGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(OptionGroup::class, 'option_group_id');
    }
}
