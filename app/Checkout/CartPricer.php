<?php

namespace App\Checkout;

use App\Enums\DishStatus;
use App\Enums\SelectionType;
use App\Models\DealItem;
use App\Models\Dish;
use App\Models\OptionChoice;
use App\Models\OptionGroup;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Prices a cart from the database. The browser's prices are never trusted:
 * every dish, choice and rule is checked again here.
 */
class CartPricer
{
    /**
     * @param  array<int, array{dishId: int, choiceIds?: array<int, int>, qty: int, note?: string|null}>  $lines
     * @param  Collection<int, Dish>|null  $dishes  From dishes(), when pricing many carts at once (the Account page).
     * @return array{items: array<int, array<string, mixed>>, errors: array<string, string>, subtotal: float, count: int}
     */
    public function price(array $lines, CarbonInterface $at, ?Collection $dishes = null): array
    {
        $dishes ??= $this->dishes(collect($lines)->pluck('dishId')->all());

        $items = [];
        $errors = [];
        $maxQty = (int) config('ember.checkout.max_quantity');

        foreach (array_values($lines) as $i => $line) {
            /** @var Dish|null $dish */
            $dish = $dishes->get($line['dishId']);
            $qty = (int) $line['qty'];

            if (! $dish || $dish->status === DishStatus::Hidden || ! $dish->category->is_visible) {
                $errors["lines.$i"] = 'This dish is no longer on the menu. Please remove it.';

                continue;
            }

            if ($dish->status === DishStatus::SoldOut) {
                $errors["lines.$i"] = "{$dish->name} is sold out today. Please remove it.";
            } elseif (! $dish->isOrderableAt($at)) {
                $errors["lines.$i"] = "{$dish->name} isn’t served at the time you chose".($dish->availability_label ? " ({$dish->availability_label})" : '').'.';
            } elseif ($missing = $dish->missingDealItem($at)) {
                $errors["lines.$i"] = "{$dish->name} includes {$missing}, which isn’t available for the time you chose.";
            } elseif ($qty < 1 || $qty > $maxQty) {
                $errors["lines.$i"] = "You can order between 1 and {$maxQty} of each dish.";
            } elseif ($problem = $this->choiceProblem($dish, $line['choiceIds'] ?? [], $at)) {
                $errors["lines.$i"] = "{$dish->name}: {$problem}";
            }

            $chosen = $this->chosenChoices($dish, $line['choiceIds'] ?? []);
            $extra = $chosen->sum(fn (array $c) => $c['price']);
            $unit = round((float) $dish->price + $extra, 2);
            $qty = max(1, min($qty, $maxQty));

            $items[] = [
                'index' => $i,
                'dishId' => $dish->id,
                'slug' => $dish->slug,
                'name' => $dish->name,
                'image' => $dish->image_url,
                'unitPrice' => $unit,
                'quantity' => $qty,
                // The set dishes in a deal come first, so the kitchen and the receipt list them.
                'choices' => [...$this->included($dish), ...$chosen->values()->all()],
                'note' => filled($line['note'] ?? null) ? trim($line['note']) : null,
                'lineTotal' => round($unit * $qty, 2),
            ];
        }

        return [
            'items' => $items,
            'errors' => $errors,
            'subtotal' => round(collect($items)->sum('lineTotal'), 2),
            'count' => (int) collect($items)->sum('quantity'),
        ];
    }

    /** @return array<int, array{group: string, name: string, price: float}> no id: there was nothing to choose */
    private function included(Dish $dish): array
    {
        return $dish->dealItems->whereNotNull('dish_id')
            ->map(fn (DealItem $item) => ['group' => 'Included', 'name' => $item->label(), 'price' => 0.0])
            ->values()->all();
    }

    /**
     * The chosen choices that really belong to this dish, priced (free groups cost nothing).
     *
     * @param  array<int, int>  $choiceIds
     * @return Collection<int, array{id: int, group: string, name: string, price: float}>
     */
    private function chosenChoices(Dish $dish, array $choiceIds): Collection
    {
        return $dish->optionGroups->flatMap(fn (OptionGroup $group) => $group->choices
            ->filter(fn (OptionChoice $c) => in_array($c->id, $choiceIds, true))
            ->map(fn (OptionChoice $c) => [
                'id' => $c->id,
                'group' => $group->title,
                'name' => $c->name,
                'price' => $group->is_free ? 0.0 : (float) $c->price,
            ]));
    }

    /** @param  array<int, int>  $choiceIds */
    private function choiceProblem(Dish $dish, array $choiceIds, CarbonInterface $at): ?string
    {
        $known = $dish->optionGroups->flatMap->choices->keyBy('id');

        foreach ($choiceIds as $id) {
            $choice = $known->get($id);

            if (! $choice) {
                return 'one of your choices is no longer offered. Please remove it and add it again.';
            }

            if (! $choice->isOffered() || ($choice->dish && ! $choice->dish->isOrderableAt($at))) {
                return "{$choice->name} isn’t available. Please remove it and choose again.";
            }
        }

        foreach ($dish->optionGroups as $group) {
            $picked = $group->choices->whereIn('id', $choiceIds)->count();

            if ($group->is_required && $picked === 0) {
                return strtolower($group->title).' is missing.';
            }

            if ($group->selection === SelectionType::Single && $picked > 1) {
                return 'please choose just one for '.strtolower($group->title).'.';
            }

            if ($group->selection === SelectionType::Multiple && $group->max_choices && $picked > $group->max_choices) {
                return "pick up to {$group->max_choices} for ".strtolower($group->title).'.';
            }
        }

        return null;
    }

    /**
     * The dishes for these ids, with everything pricing reads: about 8 queries however many there are.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Dish>
     */
    public function dishes(array $ids): Collection
    {
        return Dish::query()
            ->whereKey(array_values(array_unique($ids)))
            ->with(['category', 'optionGroups.choices.dish.category', 'dealItems.dish.category'])
            ->get()
            ->keyBy('id');
    }
}
