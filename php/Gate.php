<?php

declare(strict_types=1);

namespace Reseller;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Pterodactyl\Models\User;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/** The second door, when it is known who asks: who may be here, and what they may see of the host. */
final class Gate
{
    public function handle(Request $request, Closure $next): Response
    {
        $shop = Brand::shop($request);
        $user = $request->user();
        if ($shop !== null && $user instanceof User && ! Brand::in($user, $shop)) {
            // Also after a new password, which signs in by itself.
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return $request->expectsJson() || $request->is('api/*') ? new JsonResponse(['errors' => [['code' => 'AuthenticationException', 'status' => '401', 'detail' => 'Unauthenticated.']]], 401) : redirect('/auth/login');
        }
        // The pages and the interfaces of the host have no address here.
        abort_if($shop !== null && $request->is('panel', 'panel/*', 'api/admin', 'api/admin/*', 'api/application', 'api/application/*'), 404);
        $seller = $shop ?? ($user instanceof User ? Brand::of($user) : null);
        if ($seller === null) {
            return $next($request);
        }
        $extension = Hidden::asked($request);
        abort_if($extension !== null && Hidden::is($extension), 404);
        $name = config('app.name');
        Brand::speaks($request, (string) $name);
        config(['app.name' => $seller->title()]);
        try {
            $response = $next($request);
        } finally {
            $shop === null && config(['app.name' => $name]);
        }

        return $response instanceof JsonResponse && $request->is('api/client', 'api/client/servers/*') ? self::quiet($response, $seller->title()) : $response;
    }

    /** The names of machines are names the host has given. */
    private static function quiet(JsonResponse $response, string $name): JsonResponse
    {
        $data = $response->getData();
        if (! $data instanceof stdClass) {
            return $response;
        }
        $done = false;
        foreach (($data->object ?? null) === 'server' ? [$data] : (is_array($data->data ?? null) ? $data->data : []) as $one) {
            if (($one->object ?? null) === 'server' && isset($one->attributes->node)) {
                $one->attributes->node = $name;
                $done = true;
            }
        }

        return $done ? $response->setData($data) : $response;
    }
}
