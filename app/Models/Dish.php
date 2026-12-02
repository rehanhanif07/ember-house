<?php

namespace App\Models;

use App\Enums\Allergen;
use App\Enums\DishStatus;
use App\Enums\DishTag;
use App\Models\Concerns\HasSlug;
use App\Support\ServingWindow;
use Carbon\CarbonInterface;
use Database\Factories\DishFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string $price
 * @property string|null $compare_at_price
 * @property string|null $image_path
 * @property int|null $prep_minutes
 * @property int|null $calories
 * @property DishStatus $status
 * @property Collection<int, DishTag>|null $tags
 * @property Collection<int, Allergen>|null $allergens
 * @property string|null $allergen_note
 * @property string|null $available_from
 * @property string|null $available_until
 * @property array<int, int>|null $available_days
 * @property string|null $availability_label
 * @property int $position
 * @property-read string|null $image_url
 * @property-read Category $category
 */
#[Fillable([
    'category_id', 'name', 'slug', 'description', 'price', 'compare_at_price', 'image_path', 'prep_minutes', 'calories',
    'status', 'is_special', 'tags', 'allergens', 'allergen_note', 'available_from', 'available_until', 'available_days',
    'availability_label', 'position',
])]
class Dish extends Model
{
    /** @use HasFactory<DishFactory> */
    use HasFactory, HasSlug, SoftDeletes;

    /** Only one dish is the chef's special at a time. */
    protected static function booted(): void
    {
        static::saved(function (Dish $dish) {
            if ($dish->is_special && $dish->wasChanged('is_special')) {
                static::query()->whereKeyNot($dish->getKey())->where('is_special', true)->update(['is_special' => false]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'status' => DishStatus::class,
            'is_special' => 'boolean',
            'tags' => AsEnumCollection::of(DishTag::class),
            'allergens' => AsEnumCollection::of(Allergen::class),
            'available_days' => 'array',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsToMany<OptionGroup, $this> */
    public function optionGroups(): BelongsToMany
    {
        return $this->belongsToMany(OptionGroup::class)->withPivot('position')->orderByPivot('position');
    }

    /** @param Builder<Dish> $query */
    public function scopeOnMenu(Builder $query): void
    {
        $query->where('status', '!=', DishStatus::Hidden->value);
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn () => $this->image_path ? Storage::disk('public')->url($this->image_path) : null);
    }

    /** The deal saving shown as "Save $X", or null when there is no compare-at price. */
    public function dealSaving(): ?float
    {
        if ($this->compare_at_price === null) {
            return null;
        }

        $saving = round((float) $this->compare_at_price - (float) $this->price, 2);

        return $saving > 0 ? $saving : null;
    }

    public function hasTag(DishTag $tag): bool
    {
        return (bool) $this->tags?->contains($tag);
    }

    /** Can a customer order this for the given moment (now, or a scheduled time)? */
    public function isOrderableAt(CarbonInterface $at): bool
    {
        return $this->status === DishStatus::Available
            && ServingWindow::contains($at, $this->available_from, $this->available_until, $this->available_days)
            && $this->category->is_visible
            && $this->category->isServingAt($at);
    }
}
