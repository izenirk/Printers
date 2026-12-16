<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * JSON-страница для чистого SPA (аналог прежнего InertiaPage без Blade/HTML).
 */
final class SpaPage
{
    private static array $shared = [];

    public static function share(string|array $key, mixed $value = null): void
    {
        if (is_array($key)) {
            foreach ($key as $k => $v) {
                self::$shared[$k] = $v;
            }
        } else {
            self::$shared[$key] = $value;
        }
    }

    public static function flushShared(): void
    {
        self::$shared = [];
    }

    public static function render(string $component, array $props = []): JsonResponse
    {
        $request = request();
        $merged = array_merge(self::resolveShared($request), self::transformProps($props));
        $rootFlash = [];
        if (isset($merged['flash']) && is_array($merged['flash'])) {
            $rootFlash = $merged['flash'];
        }

        $p = $request->input('spa_path');
        $path = is_string($p) ? '/'.ltrim($p, '/') : null;
        $url = $path !== null && $path !== '' ? url($path) : $request->fullUrl();

        return response()->json([
            'component' => $component,
            'props' => $merged,
            'url' => $url,
            'flash' => $rootFlash,
        ]);
    }

    private static function resolveShared(Request $request): array
    {
        $resolved = [];
        foreach (self::$shared as $key => $value) {
            $resolved[$key] = $value instanceof \Closure ? $value($request) : $value;
        }

        return $resolved;
    }

    private static function transformProps(array $props): array
    {
        foreach ($props as $key => $value) {
            if ($value instanceof LengthAwarePaginator) {
                $props[$key] = self::paginatorToArray($value);
            } elseif ($value instanceof Collection) {
                $props[$key] = $value->values()->all();
            }
        }

        return $props;
    }

    private static function paginatorToArray(LengthAwarePaginator $p): array
    {
        $items = collect($p->items())->map(function ($item) {
            if (is_object($item) && method_exists($item, 'toArray')) {
                return $item->toArray();
            }

            return $item;
        })->values()->all();

        $last = $p->lastPage();
        $links = [];
        for ($i = 1; $i <= $last; $i++) {
            $links[] = [
                'url' => $p->url($i),
                'label' => (string) $i,
                'active' => $i === $p->currentPage(),
            ];
        }

        return [
            'data' => $items,
            'meta' => [
                'current_page' => $p->currentPage(),
                'last_page' => $last,
                'per_page' => $p->perPage(),
                'total' => $p->total(),
                'from' => $p->firstItem(),
                'to' => $p->lastItem(),
            ],
            'prev' => $p->previousPageUrl(),
            'next' => $p->nextPageUrl(),
            'links' => $links,
        ];
    }
}
