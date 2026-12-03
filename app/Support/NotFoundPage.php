<?php

namespace App\Support;

use App\Enums\DishStatus;
use App\Models\Dish;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Swaps a plain 404 on the customer site for the designed page. Admin, staff and data requests keep theirs. */
class NotFoundPage
{
    public static function for(Response $response, Request $request): Response
    {
        $isCustomerPage = $response->getStatusCode() === 404
            && ! $request->expectsJson()
            && ! $request->hasHeader('X-Livewire')
            && ! $request->is('admin', 'admin/*', 'staff', 'staff/*', 'livewire*')
            // A missing image or script needs no page, and the page needs the session the header reads.
            && pathinfo($request->path(), PATHINFO_EXTENSION) === ''
            && $request->hasSession()
            && Inertia::getShared('auth') !== null;

        if (! $isCustomerPage) {
            return $response;
        }

        return rescue(fn () => Inertia::render('not-found', [
            'path' => mb_substr('/'.ltrim($request->path(), '/'), 0, 300),
            'dishes' => Dish::query()
                ->where('status', DishStatus::Available->value)
                ->whereNotNull('image_path')
                ->whereHas('category', fn ($query) => $query->where('is_visible', true))
                ->inRandomOrder()
                ->limit(3)
                ->get()
                ->map(fn (Dish $d) => ['name' => $d->name, 'slug' => $d->slug, 'price' => (float) $d->price, 'image' => $d->image_url]),
        ])->toResponse($request)->setStatusCode(404), $response);
    }
}
