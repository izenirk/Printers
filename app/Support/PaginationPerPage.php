<?php

namespace App\Support;

use Illuminate\Http\Request;

final class PaginationPerPage
{
    public const ALLOWED = [10, 20, 25, 50, 100];

    public static function resolve(Request $request, int $default, string $param = 'per_page'): int
    {
        if (! $request->has($param)) {
            return $default;
        }

        $value = (int) $request->input($param);

        return in_array($value, self::ALLOWED, true) ? $value : $default;
    }
}
