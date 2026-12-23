<?php

namespace App\Http\Middleware;

use Closure;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

class EnsureStatefulApi extends EnsureFrontendRequestsAreStateful
{
    public function handle($request, $next)
    {
        if ($request->is('api/login') || $request->bearerToken()) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }

    protected function configureSecureCookieSessions()
    {
        config([
            'session.http_only' => true,
            'session.same_site' => config('session.same_site', 'lax'),
        ]);
    }
}
