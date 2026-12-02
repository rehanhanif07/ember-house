<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Address;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AddressController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:40'],
            'line1' => ['required', 'string', 'max:120'],
            'line2' => ['nullable', 'string', 'max:80'],
            'city' => ['required', 'string', 'max:80'],
            'postcode' => ['required', 'string', 'max:20'],
            'instructions' => ['nullable', 'string', 'max:255'],
        ], [
            'line1.required' => 'Enter the street address.',
            'city.required' => 'Enter the city.',
            'postcode.required' => 'Enter the ZIP code.',
        ]);

        $user = $request->user();
        $user->addresses()->create([...$data, 'is_default' => ! $user->addresses()->exists()]);

        return back();
    }

    public function makeDefault(Request $request, Address $address): RedirectResponse
    {
        abort_unless($address->user_id === $request->user()->id, 404);

        DB::transaction(function () use ($request, $address) {
            $request->user()->addresses()->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        });

        return back();
    }

    public function destroy(Request $request, Address $address): RedirectResponse
    {
        abort_unless($address->user_id === $request->user()->id, 404);

        $wasDefault = $address->is_default;
        $address->delete();

        if ($wasDefault) {
            $request->user()->addresses()->latest()->first()?->update(['is_default' => true]);
        }

        return back();
    }
}
