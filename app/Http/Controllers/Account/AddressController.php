<?php

namespace App\Http\Controllers\Account;

use App\Support\Region;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Operations\Operations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
            'latitude' => [Rule::requiredIf(app(Operations::class)->pinRequired()), 'nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ], [
            'line1.required' => 'Enter the street address.',
            'city.required' => 'Enter the city.',
            'postcode.required' => 'Enter the '.lcfirst(Region::labels()['postcode']).'.',
            'latitude.required' => 'Drop a pin on the map so the rider finds your door.',
        ]);

        $user = $request->user();
        $pin = ['latitude' => $data['latitude'] ?? null, 'longitude' => $data['longitude'] ?? null];
        unset($data['latitude'], $data['longitude']);
        $user->addresses()->make([...$data, 'is_default' => ! $user->addresses()->exists()])->forceFill($pin)->save();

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
