<?php

namespace App\Models;

use App\Models\Concerns\HasSlug;
use App\Support\ServingWindow;
use Carbon\CarbonInterface;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property int $position
 * @property bool $is_visible
 * @property string|null $available_from
 * @property string|null $available_until
 * @property array<int, int>|null $available_days
 */
#[Fillable(['name', 'slug', 'description', 'position', 'is_visible', 'available_from', 'available_until', 'available_days'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory, HasSlug;

    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
            'available_days' => 'array',
            'position' => 'integer',
        ];
    }

    /** @return HasMany<Dish, $this> */
    public function dishes(): HasMany
    {
        return $this->hasMany(Dish::class)->orderBy('position')->orderBy('id');
    }

    /** @param Builder<Category> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /** @param Builder<Category> $query */
    public function scopeVisible(Builder $query): void
    {
        $query->where('is_visible', true);
    }

    /** True when the category's own serving window (if any) includes the given moment. */
    public function isServingAt(CarbonInterface $at): bool
    {
        return ServingWindow::contains($at, $this->available_from, $this->available_until, $this->available_days);
    }
}
