<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Отдаёт шаблон spa.blade.php для любого «внутреннего» URL; реальный контент рендерит фронт по bootstrap JSON.
 */
final class SpaShellController extends Controller
{
    public function __invoke(Request $request): View
    {
        if (str_starts_with($request->path(), 'api')) {
            abort(404);
        }

        return view('spa');
    }
}
