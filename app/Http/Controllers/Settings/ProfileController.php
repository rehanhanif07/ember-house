<?php

namespace App\Http\Controllers\Settings;

use App\Customers\CustomerException;
use App\Customers\EraseCustomer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request, EraseCustomer $erase): RedirectResponse
    {
        $user = $request->user();

        try {
            $erase->handle($user);
        } catch (CustomerException $e) {
            throw ValidationException::withMessages(['password' => $e->getMessage()]);
        }

        // Not logout(): that would save a new remember token on the deleted account.
        Auth::guard('web')->logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
