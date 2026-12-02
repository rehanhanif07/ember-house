<?php

namespace App\Models;

use App\Enums\SelectionType;
use Database\Factories\OptionGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A reusable set of choices attached to dishes, e.g. "Burger size", "Pizza crust", "Remove (burger)".
 *
 * @property int $id
 * @property string $name
 * @property string $title
 * @property string|null $hint
 * @property SelectionType $selection
 * @property bool $is_required
 * @property int|null $max_choices
 * @property bool $is_free
 */
#[Fillable(['name', 'title', 'hint', 'selection', 'is_required', 'max_choices', 'is_free'])]
class OptionGroup extends Model
{
    /** @use HasFactory<OptionGroupFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'selection' => SelectionType::class,
            'is_required' => 'boolean',
            'is_free' => 'boolean',
            'max_choices' => 'integer',
        ];
    }

    /** @return HasMany<OptionChoice, $this> */
    public function choices(): HasMany
    {
        return $this->hasMany(OptionChoice::class)->orderBy('position')->orderBy('id');
    }

    /** @return BelongsToMany<Dish, $this> */
    public function dishes(): BelongsToMany
    {
        return $this->belongsToMany(Dish::class)->withPivot('position');
    }

    /** Customer-facing summary, e.g. "Required · pick 1" or "Optional · up to 5". */
    public function rule(): string
    {
        $need = $this->is_required ? 'Required' : 'Optional';

        if ($this->selection === SelectionType::Single) {
            return $need.' · pick 1';
        }

        return $need.($this->max_choices ? ' · up to '.$this->max_choices : ' · any number');
    }
}
