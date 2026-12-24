<?php

namespace App\Http\Middleware;

use App\Chat\Ai\ChatAssistant;
use App\Support\Region;
use App\Operations\Operations;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            // "Postcode" or "ZIP code" and examples to match (RESTAURANT_COUNTRY).
            'region' => fn () => Region::labels(),
            // The footer: Admin → Restaurant details.
            // Show the chat assistant (config ember.chatbot).
            'chatbot' => fn () => (bool) config('ember.chatbot'),
            // Free-text questions go to the AI (CHATBOT_AI); otherwise keywords only.
            'chatbotAi' => fn () => (bool) config('ember.chatbot') && ChatAssistant::enabled(),
            'site' => fn () => ['address' => config('ember.address'), 'cityLine' => config('ember.city_line'), 'phone' => config('ember.phone')],
            // For the site footer.
            'openingHours' => fn () => app(Operations::class)->week(),
            // Shown before every price; set in Admin → Hours & delivery.
            'currency' => fn () => Money::sign(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
