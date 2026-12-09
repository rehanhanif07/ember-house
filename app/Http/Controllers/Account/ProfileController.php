<?php

namespace App\Http\Controllers\Account;

use App\Concerns\SavesBirthday;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    use SavesBirthday;

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        // "Ayesha@Email.com" is the same address: stored in lowercase so signing in always works.
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+()\-.\s]{7,30}$/'],
        ], [
            'first_name.required' => 'Enter your first name.',
            'phone.regex' => 'Enter a phone number using digits, spaces, + or brackets.',
        ]);

        $user->fill([
            'name' => trim($data['first_name'].' '.($data['last_name'] ?? '')),
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
        ]);

        // Only when the form sent it, so other callers don't clear it.
        if ($request->has('birth_month')) {
            $this->setBirthday($user, $this->birthdayFrom($request->only('birth_month', 'birth_day')));
        }

        // A new email address has to be verified again.
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($user->wasChanged('email')) {
            $user->sendEmailVerificationNotification();
        }

        return back()->with('status', 'profile-saved');
    }
}
