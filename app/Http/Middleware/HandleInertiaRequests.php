<?php

namespace App\Http\Middleware;

use App\Support\PaginationPerPage;
use App\Support\SpaPage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        SpaPage::flushShared();

        SpaPage::share([
            'auth' => fn () => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'full_name' => $request->user()->full_name,
                    'login' => $request->user()->login,
                    'isSenior' => $request->user()->isSenior(),
                ] : null,
            ],
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'importDetails' => $request->session()->get('importDetails'),
                'dashboard_script_status' => $request->session()->get('dashboard_script_status'),
                'dashboard_script_error' => $request->session()->get('dashboard_script_error'),
                'analytics_script_status' => $request->session()->get('analytics_script_status'),
                'analytics_script_error' => $request->session()->get('analytics_script_error'),
            ],
            'errors' => fn () => self::flashErrors($request),
            'pagination' => fn () => [
                'perPageOptions' => PaginationPerPage::ALLOWED,
            ],
        ]);

        return $next($request);
    }

    private static function flashErrors(Request $request): object
    {
        $errors = $request->session()->get('errors');
        if ($errors === null) {
            return (object) [];
        }
        $messages = $errors instanceof \Illuminate\Support\ViewErrorBag
            ? $errors->getBag('default')->getMessages()
            : $errors->getMessages();
        $flat = [];
        foreach ($messages as $key => $msgs) {
            $flat[$key] = is_array($msgs) ? (string) ($msgs[0] ?? '') : (string) $msgs;
        }

        return (object) $flat;
    }
}
