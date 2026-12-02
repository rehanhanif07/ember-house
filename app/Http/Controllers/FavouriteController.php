<?php

namespace App\Http\Controllers;

use App\Models\Dish;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FavouriteController extends Controller
{
    /** Save a dish with the heart. */
    public function store(Request $request, Dish $dish): RedirectResponse
    {
        $request->user()->favouriteDishes()->syncWithoutDetaching([$dish->id]);

        return back();
    }

    /** Remove a saved dish. */
    public function destroy(Request $request, Dish $dish): RedirectResponse
    {
        $request->user()->favouriteDishes()->detach($dish->id);

        return back();
    }
}
