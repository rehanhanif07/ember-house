<?php

namespace App\Http\Controllers;

use App\Http\Responses\SendUserHome;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** An invited team member chooses their password. The link is signed, expires and works once. */
class TeamInviteController extends Controller
{
    public function show(Request $request, User $user, int $stamp): Response
    {
        $this->mustBeCurrent($user, $stamp);

        return Inertia::render('auth/accept-invite', [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->teamRole()->label(),
            'action' => $request->fullUrl(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request, User $user, int $stamp): RedirectResponse
    {
        $this->mustBeCurrent($user, $stamp);

        $data = $request->validate(['password' => ['required', 'string', Password::default()]]);

        // Opening the emailed link proves the address is theirs.
        $user->forceFill(['password' => $data['password'], 'email_verified_at' => now(), 'invited_at' => null])->save();

        Auth::login($user);
        $request->session()->regenerate();

        return redirect(SendUserHome::pathFor($user));
    }

    private function mustBeCurrent(User $user, int $stamp): void
    {
        abort_unless(
            $user->invited_at?->getTimestamp() === $stamp && $user->teamRole() !== null,
            410,
            'This invitation has already been used or replaced. Ask the owner for a new one.',
        );
    }
}
