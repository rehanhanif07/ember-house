<?php

namespace App\Http\Controllers;

use App\Enums\Allergen;
use App\Models\Dish;
use App\Support\Policies;
use Inertia\Inertia;
use Inertia\Response;

/** Privacy, terms, refunds and the allergen guide. */
class PolicyController extends Controller
{
    public function __invoke(Policies $policies, string $policy): Response
    {
        $all = $policies->all();

        return Inertia::render('policies', [
            'current' => $policy,
            'documents' => array_map(fn (array $p) => ['title' => $p['title'], 'short' => $p['short']], $all),
            'policy' => $all[$policy],
            'updated' => Policies::UPDATED,
            'isDraft' => ! config('ember.policies_reviewed'),
            'phone' => config('ember.phone'),
            'allergens' => $policy === 'allergens' ? Allergen::options() : [],
            'dishes' => $policy === 'allergens' ? $this->dishes() : [],
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function dishes(): array
    {
        return Dish::query()
            ->onMenu()
            ->whereHas('category', fn ($query) => $query->where('is_visible', true))
            ->with('category')
            ->get()
            ->sortBy(fn (Dish $d) => [$d->category->position, $d->position])
            ->values()
            ->map(fn (Dish $d) => [
                'name' => $d->name,
                'category' => $d->category->name,
                // Null means nobody has filled it in, which isn't the same as "none".
                'allergens' => $d->allergens?->map(fn (Allergen $a) => $a->value)->values()->all(),
                'note' => $d->allergen_note,
            ])
            ->all();
    }
}
