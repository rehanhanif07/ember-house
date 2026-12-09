<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells search engines not to list anything but the public website: accounts, checkout,
 * order and booking pages, sign-in screens, staff screens and the admin stay out of results.
 * New pages are private unless added here. Until ALLOW_SEARCH_ENGINES is on, every page is.
 */
class KeepPrivatePagesOutOfSearch
{
    /** Pages people should find on Google. */
    public const PUBLIC = ['/', 'menu', 'contact', 'policies', 'policies/*', 'reservations'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $public = config('ember.search_engines')
            && $request->isMethod('GET') && $response->getStatusCode() === 200 && $request->is(...self::PUBLIC);

        if (! $public && ! $response->headers->has('X-Robots-Tag')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
