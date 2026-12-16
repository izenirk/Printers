<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Для запросов Accept: application/json заменяет HTTP-редирект на JSON { redirect },
 * чтобы axios в SPA не следовал за 302 к HTML.
 */
final class ConvertRedirectToJsonForSpa
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->expectsJson()) {
            return $response;
        }

        if (! $response instanceof RedirectResponse) {
            return $response;
        }

        return response()->json([
            'redirect' => $response->getTargetUrl(),
            'flash' => self::flashPayload($request),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private static function flashPayload(Request $request): array
    {
        $keys = [
            'success',
            'error',
            'dashboard_script_status',
            'dashboard_script_error',
            'analytics_script_status',
            'analytics_script_error',
        ];

        $out = [];
        foreach ($keys as $key) {
            $value = $request->session()->get($key);
            if (is_string($value) && trim($value) !== '') {
                $out[$key] = $value;
            }
        }

        return $out;
    }
}
