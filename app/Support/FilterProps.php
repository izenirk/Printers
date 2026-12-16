<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Единый формат props.filters для Inertia: все ключи всегда присутствуют,
 * чтобы фронт не терял сброшенные поля и совпадал с query string.
 */
final class FilterProps
{
    /**
     * @param  array<int, string>  $keys
     * @param  array<string, scalar|null>  $defaults
     * @return array<string, string>
     */
    public static function strings(Request $request, array $keys, array $defaults = []): array
    {
        $out = [];
        foreach ($keys as $key) {
            $fallback = array_key_exists($key, $defaults) ? $defaults[$key] : '';
            $fallback = $fallback === null ? '' : (is_scalar($fallback) ? (string) $fallback : '');
            $val = $request->input($key, $fallback);
            if ($val === null) {
                $out[$key] = $fallback;
            } elseif (is_scalar($val)) {
                $out[$key] = (string) $val;
            } else {
                $out[$key] = $fallback;
            }
        }

        return $out;
    }
}
