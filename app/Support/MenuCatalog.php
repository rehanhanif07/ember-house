<?php

namespace App\Support;

use App\Enums\Allergen;
use App\Enums\DishStatus;
use App\Enums\DishTag;
use App\Enums\Fulfilment;
use App\Enums\SelectionType;
use App\Models\Category;
use App\Models\DealItem;
use App\Models\Dish;
use App\Models\OnlineOrdering;
use App\Models\OptionChoice;
use App\Models\OptionGroup;
use App\Models\User;
use App\Operations\Operations;
use App\Ordering\OrderWindows;
use Carbon\CarbonImmutable;

/**
 * Builds what the customer menu page needs: visible categories with their
 * on-menu dishes, the option groups those dishes use, and ordering settings.
 */
class MenuCatalog
{
    /** @return array<string, mixed> */
    public function forCustomer(?User $user): array
    {
        $categories = Category::query()
            ->visible()
            ->ordered()
            ->with(['dishes' => fn ($query) => $query->onMenu()->where(fn ($shown) => $shown->where('show_on_menu', true)->orWhere('show_on_home', true))
                ->with(['optionGroups:id', 'dealItems.dish.category'])])
            ->get()
            ->filter(fn (Category $category) => $category->dishes->isNotEmpty())
            ->values();

        $groupIds = $categories->flatMap(fn (Category $c) => $c->dishes->flatMap(fn (Dish $d) => $d->optionGroups->pluck('id')))->unique();

        $groups = OptionGroup::query()
            ->whereKey($groupIds)
            ->with('choices.dish.category')
            ->get();

        $special = $categories->flatMap->dishes->first(fn (Dish $d) => $d->is_special && $d->status === DishStatus::Available);

        return [
            'categories' => $categories->map(fn (Category $c) => $this->category($c))->all(),
            'optionGroups' => $groups->mapWithKeys(fn (OptionGroup $g) => [$g->id => $this->group($g)])->all(),
            'specialId' => $special?->id,
            'favouriteIds' => $user ? $user->favouriteDishes()->pluck('dishes.id')->all() : [],
            'tags' => DishTag::options(),
            'ordering' => $this->ordering(),
        ];
    }

    /** @return array<string, mixed> */
    private function category(Category $category): array
    {
        return [
            'id' => $category->id,
            'slug' => $category->slug,
            'name' => $category->name,
            'description' => $category->description,
            'window' => $this->window($category->available_from, $category->available_until, $category->available_days),
            'dishes' => $category->dishes->map(fn (Dish $d) => $this->dish($d))->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function dish(Dish $dish): array
    {
        return [
            'id' => $dish->id,
            'slug' => $dish->slug,
            'name' => $dish->name,
            'description' => $dish->description,
            'price' => (float) $dish->price,
            'compareAtPrice' => $dish->compare_at_price !== null ? (float) $dish->compare_at_price : null,
            'image' => $dish->image_url,
            'prepMinutes' => $dish->prep_minutes,
            'soldOut' => $dish->status === DishStatus::SoldOut || $dish->missingDealItem() !== null,
            // Homepage-only deals open from their link but aren't in the list.
            'listed' => $dish->show_on_menu,
            'included' => $dish->dealItems->map(fn (DealItem $i) => $i->label())->all(),
            'tags' => $dish->tags?->map(fn (DishTag $t) => $t->value)->values()->all() ?? [],
            'allergens' => $dish->allergens?->map(fn (Allergen $a) => $a->label())->values()->all() ?? [],
            'allergenNote' => $dish->allergen_note,
            'window' => $this->window($dish->available_from, $dish->available_until, $dish->available_days),
            'availabilityLabel' => $dish->availability_label,
            'optionGroupIds' => $dish->optionGroups->pluck('id')->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function group(OptionGroup $group): array
    {
        return [
            'id' => $group->id,
            'title' => $group->title,
            'hint' => $group->hint,
            'multiple' => $group->selection === SelectionType::Multiple,
            'required' => (bool) $group->is_required,
            'max' => $group->max_choices,
            'free' => (bool) $group->is_free,
            'choices' => $group->choices->map(fn (OptionChoice $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'note' => $c->note,
                'price' => (float) $c->price,
                'isDefault' => (bool) $c->is_default,
                'available' => $c->isOffered(),
            ])->all(),
        ];
    }

    /**
     * @param  array<int, int|string>|null  $days
     * @return array{from: string|null, until: string|null, days: array<int, int>}|null
     */
    private function window(?string $from, ?string $until, ?array $days): ?array
    {
        if ($from === null && $until === null && empty($days)) {
            return null;
        }

        return [
            'from' => $from ? substr($from, 0, 5) : null,
            'until' => $until ? substr($until, 0, 5) : null,
            'days' => array_values(array_map('intval', $days ?? [])),
        ];
    }

    /** @return array<string, mixed> */
    public function ordering(): array
    {
        $now = CarbonImmutable::now(config('ember.timezone'));
        $o = config('ember.ordering');
        $online = OnlineOrdering::current();
        $operations = app(Operations::class);

        return [
            'today' => $now->toDateString(),
            'nowMinutes' => $now->hour * 60 + $now->minute,
            // First and last order time per day from today; null when there's no ordering.
            'days' => array_map(fn (int $i) => $operations->orderingOn($now->startOfDay()->addDays($i)), range(0, (int) $o['schedule_days'])),
            'slots' => ['delivery' => $operations->slotMinutes(Fulfilment::Delivery), 'pickup' => $operations->slotMinutes(Fulfilment::Pickup)],
            'scheduleDays' => $o['schedule_days'],
            'scheduleLeadMinutes' => (int) $operations->get('notice'),
            'asapLeadMinutes' => $o['asap_lead_minutes'],
            // With distance bands, the nearest band's: "from".
            'deliveryFee' => ($bands = $operations->bands()) && $operations->pin() ? $bands[0]['fee'] : (float) $operations->get('delivery_fee'),
            'deliveryFeeFrom' => $operations->bands() !== [] && $operations->pin() !== null && count(array_unique(array_column($operations->bands(), 'fee'))) > 1,
            'freeDeliveryOver' => (float) $operations->get('free_over'),
            'deliveryEta' => $online->quoted(config('ember.delivery.eta')),
            'pickupEta' => $online->quoted(config('ember.pickup.eta')),
            'paused' => $online->isPaused(),
            'windowMinutes' => OrderWindows::length(),
            'closedWindows' => app(OrderWindows::class)->closedFrom($now, (int) $o['schedule_days'] + 1),
        ];
    }
}
