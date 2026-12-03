<?php

namespace App\Http\Responses;

use App\Enums\Ability;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\RegisterResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Contracts\VerifyEmailResponse;

/**
 * Where people land after signing in, registering or verifying their email.
 * Team members go to the admin panel; customers go back to what they were
 * doing (checkout, for example) or to the menu. Never the starter dashboard.
 */
class SendUserHome implements LoginResponse, RegisterResponse, TwoFactorLoginResponse, VerifyEmailResponse
{
    public static function pathFor(?User $user): string
    {
        return match (true) {
            // Kitchen staff go straight to the kitchen display.
            $user?->hasRole('kitchen') === true && $user->can(Ability::KitchenView->value) => '/staff/kitchen',
            // Front-of-house staff go to the orders board.
            $user?->hasRole('staff') === true && $user->can(Ability::OrdersManage->value) => '/staff/orders',
            $user?->can(Ability::DashboardAccess->value) === true => '/admin',
            default => '/menu',
        };
    }

    /** @param  Request  $request */
    public function toResponse($request): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        $path = self::pathFor($request->user());

        if ($request->routeIs('verification.verify')) {
            $path .= '?verified=1';
        }

        return redirect()->intended($path);
    }
}
