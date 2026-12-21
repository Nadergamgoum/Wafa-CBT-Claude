<?php

namespace App\Http\Middleware;

use App\Portal\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * V5.2: refuses the operational routes of a portal module until WAFA Admin switches it on (Feature switches).
 * Page visits return to the module's preview page; anything else (POST, JSON, file links) gets 403. Nothing is
 * created, saved, uploaded or sent while the module is off. Usage: ->middleware('portal.feature:support').
 */
class PortalFeatureLive
{
    protected const HOME = ['support' => 'client.support.index', 'policies' => 'client.policies', 'requests' => 'client.requests.index'];

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        if (Features::on($feature)) {
            return $next($request);
        }
        if ($request->isMethod('GET') && ! $request->expectsJson() && ! str_contains((string) $request->route()?->getName(), '.file')
            && isset(self::HOME[$feature])) {
            return redirect()->route(self::HOME[$feature])->with('portal_status', __('portal.soon_prepared'));
        }
        abort(403);
    }
}
