<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSenior
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user() || !$request->user()->isSenior()) {
            abort(403, 'Доступ разрешён только старшим сотрудникам.');
        }
        return $next($request);
    }
}
