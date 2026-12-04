<?php

namespace App\Http\Controllers;

use App\Enums\DishStatus;
use App\Enums\DishTag;
use App\Models\Category;
use App\Models\Dish;
use App\Operations\Operations;
use App\Site\HomeHero;
use App\Support\Money;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    private const FEATURED = 9;

    private const DEALS = 6;

    public function __invoke(Operations $operations, HomeHero $hero): Response
    {
        $dishes = Dish::query()
            ->where('status', DishStatus::Available->value)
            ->whereHas('category', fn ($q) => $q->where('is_visible', true))
            ->with(['category', 'dealItems.dish.category'])
            ->get();

        $deals = $dishes->filter(fn (Dish $d) => $d->hasTag(DishTag::Deal) && $d->show_on_home && $d->missingDealItem() === null)
            ->sortBy(fn (Dish $d) => [$d->category->position, $d->position])
            ->take(self::DEALS)
            ->values();

        $featured = $this->featured($dishes->reject(fn (Dish $d) => $d->hasTag(DishTag::Deal)));
        $special = $dishes->first(fn (Dish $d) => $d->is_special);
        // The header's dish: the chef's special, or else the top guest favourite, unless one is chosen in Admin → Home page.
        $auto = $special?->image_path ? $special : $featured->first();
        $settings = $hero->all();
        $chosen = is_numeric($settings['card_dish']) ? $dishes->first(fn (Dish $d) => $d->id === (int) $settings['card_dish'] && $d->image_path) : null;
        $dish = $chosen ?? $auto;
        $card = $settings['card_dish'] === 'none' || ! $dish ? null : [
            ...$this->card($dish),
            'label' => trim((string) $settings['card_label']) ?: ($dish->is($special) ? 'Chef’s special' : 'Guest favourite'),
        ];

        return Inertia::render('home', [
            'hero' => $hero->forPage($dish?->image_url, $dish?->name),
            'special' => $card,
            // Cheapest dish people come for (drinks and sides would make this meaningless).
            'fromPrice' => $featured->isEmpty() ? null : (float) $featured->min('price'),
            'featured' => $featured->map(fn (Dish $d) => $this->card($d))->all(),
            'categories' => Category::query()->ordered()
                ->whereIn('id', $featured->pluck('category_id')->unique())
                ->get(['slug', 'name']),
            'deals' => $deals->map(fn (Dish $d) => [
                ...$this->card($d),
                'badge' => $d->dealSaving() ? 'Save '.Money::format(floor($d->dealSaving()), 0) : $d->availability_label,
            ])->all(),
            'restaurant' => [
                'address' => config('ember.address'),
                'cityLine' => config('ember.city_line'),
                'phone' => config('ember.phone'),
                'email' => config('ember.email'),
                'hours' => $operations->hours(),
                'founded' => config('ember.founded'),
            ],
            'reviews' => config('ember.reviews'),
        ]);
    }

    /**
     * Chef's picks and bestsellers first, then the rest of the menu in order. Only dishes with a photo.
     *
     * @param  Collection<int, Dish>  $dishes
     * @return Collection<int, Dish>
     */
    private function featured(Collection $dishes): Collection
    {
        return $dishes
            ->filter(fn (Dish $d) => $d->image_path !== null)
            ->sortBy(fn (Dish $d) => [
                $d->hasTag(DishTag::ChefsPick) || $d->hasTag(DishTag::Bestseller) || $d->is_special ? 0 : 1,
                $d->category->position,
                $d->position,
            ])
            ->take(self::FEATURED)
            ->sortBy(fn (Dish $d) => [$d->category->position, $d->position])
            ->values();
    }

    /** @return array<string, mixed> */
    private function card(Dish $dish): array
    {
        $tag = $dish->tags?->first();

        return [
            'slug' => $dish->slug,
            'name' => $dish->name,
            'description' => $dish->description,
            'price' => (float) $dish->price,
            'image' => $dish->image_url,
            'prepMinutes' => $dish->prep_minutes,
            'tag' => $tag instanceof DishTag ? $tag->label() : $dish->category->name,
            'category' => $dish->category->slug,
        ];
    }
}
