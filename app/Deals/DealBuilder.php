<?php

namespace App\Deals;

use App\Enums\Allergen;
use App\Enums\DishStatus;
use App\Enums\DishTag;
use App\Enums\SelectionType;
use App\Models\Category;
use App\Models\DealItem;
use App\Models\Dish;
use App\Models\OptionGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deals are dishes made of other dishes. This works out what the parts cost, keeps
 * the deal's price, allergens and "pick any drink" choices right, and updates them
 * when a dish inside changes.
 */
class DealBuilder
{
    /**
     * When a deal can be ordered.
     *
     * @var array<string, array{label: string, from: string|null, until: string|null, days: array<int, int>|null, note: string|null}>
     */
    public const SCHEDULES = [
        'always' => ['label' => 'Every day', 'from' => null, 'until' => null, 'days' => null, 'note' => null],
        'weekday' => ['label' => 'Weekdays 12–4 pm', 'from' => '12:00', 'until' => '16:00', 'days' => [1, 2, 3, 4, 5], 'note' => 'Weekdays 12–4 pm'],
        'weekend' => ['label' => 'Fri–Sun only', 'from' => null, 'until' => null, 'days' => [5, 6, 7], 'note' => 'Fri–Sun only'],
        'dinner' => ['label' => 'Every day from 5 pm', 'from' => '17:00', 'until' => null, 'days' => null, 'note' => 'From 5 pm'],
    ];

    /** @return Builder<Dish> */
    public function deals(): Builder
    {
        return Dish::query()->where(fn (Builder $query) => $query->whereHas('dealItems')->orWhereJsonContains('tags', DishTag::Deal->value));
    }

    /**
     * Dishes that can go in a deal: anything on the menu that isn't a deal itself.
     *
     * @return Builder<Dish>
     */
    public function parts(): Builder
    {
        return Dish::query()->onMenu()->whereDoesntHave('dealItems')
            ->where(fn (Builder $query) => $query->whereNull('tags')->orWhereJsonDoesntContain('tags', DishTag::Deal->value));
    }

    /**
     * What the items cost bought separately. A customer's choice counts as the cheapest
     * dish in that category, so a saving is never overstated.
     *
     * @param  iterable<array{dish_id: int|null, category_id: int|null, quantity: int}|DealItem>  $items
     */
    public function worth(iterable $items, bool $dearest = false): float
    {
        $total = 0.0;

        foreach ($items as $item) {
            $price = $item['dish_id']
                ? Dish::withTrashed()->whereKey($item['dish_id'])->value('price')
                : $this->parts()->where('category_id', $item['category_id'])->{$dearest ? 'max' : 'min'}('price');
            $total += (float) $price * $item['quantity'];
        }

        return round($total, 2);
    }

    public function price(string $pricing, float $fixed, int $percent, float $worth): float
    {
        return $pricing === 'percent' ? round($worth * (1 - $percent / 100), 2) : round($fixed, 2);
    }

    /**
     * @param  array{name: string, description: string|null, pricing: string, price: float, percent: int, schedule: string, show_on_home: bool, show_on_menu: bool, image_path: string|null}  $data
     * @param  array<int, array{id: int|null, dish_id: int|null, category_id: int|null, quantity: int}>  $items
     * @param  array<int, int>  $extraGroups  other option groups to keep, like spice level
     */
    public function save(?Dish $deal, array $data, array $items, array $extraGroups): Dish
    {
        return DB::transaction(function () use ($deal, $data, $items, $extraGroups) {
            $deal ??= new Dish(['category_id' => $this->category()->id, 'status' => DishStatus::Available, 'position' => 0]);
            $schedule = self::SCHEDULES[$data['schedule']] ?? null;

            $deal->fill([
                'name' => $data['name'],
                'description' => $data['description'],
                'image_path' => $data['image_path'],
                'price' => $this->price($data['pricing'], $data['price'], $data['percent'], $this->worth($items)),
                'tags' => collect($deal->tags ?? [])->push(DishTag::Deal)->unique()->values()->all(),
                'deal_pricing' => $data['pricing'],
                'deal_percent' => $data['percent'],
                'show_on_home' => $data['show_on_home'],
                'show_on_menu' => $data['show_on_menu'],
                // Hours set in Menu → Dishes stay unless one of the buttons is picked.
                ...($schedule ? [
                    'available_from' => $schedule['from'],
                    'available_until' => $schedule['until'],
                    'available_days' => $schedule['days'],
                    'availability_label' => $schedule['note'],
                ] : []),
            ])->save();

            $kept = [];

            foreach (array_values($items) as $i => $item) {
                $row = $deal->dealItems()->find($item['id'] ?? 0) ?? $deal->dealItems()->make();
                $row->fill(['dish_id' => $item['dish_id'], 'category_id' => $item['category_id'], 'quantity' => $item['quantity'], 'position' => $i])->save();
                $kept[] = $row->id;
            }

            $deal->dealItems()->whereKeyNot($kept)->delete();
            $deal->syncOptionGroups($extraGroups);
            $this->refresh($deal);

            return $deal->refresh();
        });
    }

    /** After a dish changed: its name, price, allergens, category or whether it's on the menu. */
    public function dishChanged(Dish $dish): void
    {
        $categories = array_filter([$dish->category_id, $dish->getPrevious()['category_id'] ?? null]);

        Dish::query()
            ->whereHas('dealItems', fn (Builder $query) => $query->where('dish_id', $dish->id)->orWhereIn('category_id', $categories))
            ->get()
            ->each(fn (Dish $deal) => $this->refresh($deal));
    }

    /** Bring a deal back in line with the dishes inside it. */
    public function refresh(Dish $deal): void
    {
        $items = $deal->dealItems()->with(['dish', 'category'])->get();

        if ($items->isEmpty()) {
            return;
        }

        $worth = $this->worth($items);
        $price = $this->price($deal->deal_pricing ?? 'fixed', (float) $deal->price, (int) $deal->deal_percent, $worth);
        $picks = $items->contains(fn (DealItem $i) => $i->dish_id === null);
        $allergens = $this->allergens($items);

        // Quietly: a deal's own save shouldn't start this again.
        $deal->forceFill([
            'price' => $price,
            'compare_at_price' => $worth > $price ? $worth : null,
            'allergens' => $allergens,
            'allergen_note' => match (true) {
                $allergens === null => 'Please ask us about allergens in this deal.',
                $picks => 'Depends on what you choose. Check the allergen guide for each item.',
                default => 'See the allergen guide for each item.',
            },
        ])->saveQuietly();

        $this->syncChoices($deal, $items);
    }

    /**
     * Everything that could be in the deal, whatever the customer picks. Null when any
     * dish hasn't been filled in, because we can't promise anything then.
     *
     * @param  Collection<int, DealItem>  $items
     * @return array<int, Allergen>|null
     */
    private function allergens(Collection $items): ?array
    {
        $dishes = $items->flatMap(fn (DealItem $i) => $i->dish_id
            ? [$i->dish]
            : $this->parts()->where('category_id', $i->category_id)->get()->all());

        return $dishes->contains(fn (Dish $d) => $d->allergens === null)
            ? null
            : $dishes->flatMap(fn (Dish $d) => $d->allergens)->unique()->values()->all();
    }

    /**
     * One required "choose one" group per item the customer picks, offering the dishes in
     * that category. Existing choices keep their ids, so orders in progress still work.
     *
     * @param  Collection<int, DealItem>  $items
     */
    private function syncChoices(Dish $deal, Collection $items): void
    {
        $order = $deal->optionGroups()->whereNull('deal_item_id')->count();

        foreach ($items as $item) {
            $picks = $item->category_id ? $item->quantity : 0;
            $item->groups()->where('deal_pick', '>', $picks)->delete();

            $dishes = $picks ? $this->parts()->where('category_id', $item->category_id)->orderBy('position')->get() : collect();

            for ($n = 1; $n <= $picks; $n++) {
                $group = $item->groups()->where('deal_pick', $n)->first() ?? new OptionGroup;
                $group->forceFill([
                    'deal_item_id' => $item->id,
                    'deal_pick' => $n,
                    'name' => "Deal item {$item->id}, pick {$n}",
                    'title' => $this->title($item->category->name).($picks > 1 ? " ({$n} of {$picks})" : ''),
                    'hint' => 'Choose 1 · included',
                    'selection' => SelectionType::Single,
                    'is_required' => true,
                    'is_free' => false,
                ])->save();

                foreach ($dishes->values() as $i => $dish) {
                    $group->choices()->updateOrCreate(['dish_id' => $dish->id], ['name' => $dish->name, 'price' => 0, 'position' => $i, 'is_available' => true]);
                }

                $group->choices()->whereNotIn('dish_id', $dishes->pluck('id'))->delete();
                $deal->optionGroups()->syncWithoutDetaching([$group->id => ['position' => ++$order]]);
            }
        }
    }

    /** "Drinks" becomes "Choose your drink", "From the grill" becomes "Choose from the grill". */
    private function title(string $category): string
    {
        return str_starts_with(strtolower($category), 'from ')
            ? 'Choose '.lcfirst($category)
            : 'Choose your '.str($category)->lower()->singular();
    }

    private function category(): Category
    {
        return Category::query()->where('slug', 'deals-combos')->first()
            ?? $this->deals()->with('category')->first()?->category
            ?? Category::query()->create(['name' => 'Deals & combos', 'slug' => 'deals-combos', 'position' => 0, 'is_visible' => true]);
    }
}
