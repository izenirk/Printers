<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ThrottleNonInertiaPageRefresh
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET')) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->headers->has('x-requested-with')) {
            return $next($request);
        }

        $userId = optional($request->user())->id ?? 'guest';
        $key = sprintf(
            'non-inertia-refresh:%s:%s:%s',
            $userId,
            $request->path(),
            md5(http_build_query($request->query()))
        );

        // Разрешаем один одинаковый запрос раз в 2 секунды.
        if (! Cache::add($key, 1, now()->addSeconds(2))) {
            return response('', 204);
        }

        return $next($request);
    }
}
