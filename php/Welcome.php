<?php

declare(strict_types=1);

namespace Reseller;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** The first door: does this request come to the address of a seller? Then everything behind it goes by their name. */
final class Welcome
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $seller = Address::seller($request->getHost());
        } catch (Throwable) {
            // The tables are not there yet, or not any more.
            $seller = null;
        }
        if ($seller === null) {
            return $next($request);
        }
        $names = ['app.name', 'session.cookie', 'session.domain', 'sanctum.stateful'];
        $before = array_combine($names, array_map(fn (string $one): mixed => config($one), $names));
        Brand::at($request, $seller, (string) $before['app.name']);
        // A page at this address is a page of the panel, so its programs may ask with the session. The usual name of
        // the cookie is made of the name of the panel. app.url stays as it is: the nodes know the panel by it.
        config(['app.name' => $seller->title(), 'session.cookie' => 'panel_session', 'session.domain' => null, 'sanctum.stateful' => [...(array) $before['sanctum.stateful'], $request->getHttpHost()]]);
        app('session')->driver()->setName('panel_session');
        try {
            return $next($request);
        } finally {
            config($before);
            app('session')->driver()->setName($before['session.cookie']);
        }
    }
}
