<?php

namespace App\Http\Middleware;

use App\Portal\Requests\RequestTypes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * V5.1: while WAFA Admin has not switched client service requests on, every request page, API and submission other
 * than the "Coming soon" Services page is refused on the server: page visits return to the Services page, anything
 * else (POST, JSON, file links) gets 403. Nothing is created, saved, uploaded or sent.
 */
class PortalRequestsLive
{
    public function handle(Request $request, Closure $next): Response
    {
        if (RequestTypes::live()) {
            return $next($request);
        }
        if ($request->isMethod('GET') && ! $request->expectsJson() && ! $request->routeIs('client.requests.file')) {
            return redirect()->route('client.requests.index')->with('portal_status', __('portal.req.soon.redirect'));
        }
        abort(403);
    }
}
