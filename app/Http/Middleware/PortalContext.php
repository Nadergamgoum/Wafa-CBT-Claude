<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Client portal guard rails: 404 unless the portal is enabled, portal language (EN/AR) from the
 * session, signed-in client users must still be active, and every response is private, uncached
 * and never indexed.
 */
class PortalContext
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('portal.enabled'), 404);

        $user = auth('client')->user();
        if ($user && (! $user->is_active || ! $user->client?->is_active)) {
            auth('client')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson() ? response()->json(['message' => 'Unauthenticated.'], 401) : redirect()->route('client.login');
        }

        $locale = $request->session()->get('portal_locale', $user?->locale ?: 'en');
        app()->setLocale(in_array($locale, ['en', 'ar'], true) ? $locale : 'en');

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Cache-Control', 'no-store, private, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }
}
