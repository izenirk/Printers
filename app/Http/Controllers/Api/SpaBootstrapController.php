<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\ArchivedItemsController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\HandbookController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SupplyController;
use App\Http\Controllers\TransferOperationController;
use App\Http\Controllers\UserManagementController;
use App\Models\Application;
use App\Models\Device;
use App\Services\ExternalMonitoring\ExternalRequestDetailsFetcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Единая точка загрузки JSON для SPA: по query path проксирует в соответствующий контроллер/метод,
 * возвращая структуру как у Inertia (component + props) для рендера во Vue.
 */
final class SpaBootstrapController extends Controller
{
    public function __invoke(Request $request): JsonResponse|Response
    {
        $path = '/'.ltrim((string) $request->query('path', '/'), '/');
        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }
        if ($path === '') {
            $path = '/';
        }

        $query = $request->query->all();
        unset($query['path']);

        $sub = $request->duplicate(
            query: $query,
            request: array_merge($request->request->all(), ['spa_path' => $path === '/' ? '/' : $path]),
            attributes: [],
            cookies: $request->cookies->all(),
            files: $request->files->all(),
            server: $request->server->all(),
        );

        if ($path === '/' || $path === '/login') {
            if (Auth::check()) {
                return response()->json(['redirect' => url('/dashboard')]);
            }

            return app(LoginController::class)->showLoginForm($sub);
        }

        if (! Auth::check()) {
            return app(LoginController::class)->showLoginForm($sub);
        }

        return match (true) {
            $path === '/dashboard' => app(DashboardController::class)($sub),
            $path === '/devices' => app(DeviceController::class)->index($sub),
            $path === '/devices/create' => $this->senior($request, fn () => app(DeviceController::class)->create($sub)),
            $path === '/supplies' => app(SupplyController::class)->index($sub),
            $path === '/applications' => app()->call([app(ApplicationController::class), 'index'], ['request' => $sub]),
            $path === '/monitoring' => app(MonitoringController::class)->index($sub),
            $path === '/users' => $this->senior($request, fn () => app(UserManagementController::class)->index($sub)),
            $path === '/reports' => app(ReportController::class)->index($sub),
            $path === '/reports/completed-applications' => app(ReportController::class)->completedApplications($sub),
            $path === '/analytics' => app(AnalyticsController::class)->index($sub),
            $path === '/analytics/supplies' => app(AnalyticsController::class)->supplies($sub),
            $path === '/analytics/toner' => app(AnalyticsController::class)->toner($sub),
            $path === '/analytics/charts' => app(AnalyticsController::class)->charts($sub),
            $path === '/analytics/metrics' => app(AnalyticsController::class)->metrics($sub),
            $path === '/analytics/availability' => app(AnalyticsController::class)->availability($sub),
            $path === '/analytics/employees' => app(AnalyticsController::class)->employees($sub),
            $path === '/analytics/applications' => app(AnalyticsController::class)->applications($sub),
            $path === '/archive' => app(ArchiveController::class)->index($sub),
            $path === '/archived' => app(ArchivedItemsController::class)->index($sub),
            $path === '/handbooks' => app(HandbookController::class)->index($sub),
            $path === '/transfer-operations' => $this->senior($request, fn () => app(TransferOperationController::class)->index($sub)),
            $path === '/transfer-operations/create' => $this->senior($request, fn () => app(TransferOperationController::class)->create($sub)),
            str_starts_with($path, '/devices/') && str_ends_with($path, '/edit') => $this->senior($request, fn () => $this->deviceEdit($sub, $path)),
            $path === '/applications/create' => app(ApplicationController::class)->create($sub),
            str_starts_with($path, '/applications/') => $this->applicationShow($sub, $path),
            default => response()->json(['message' => 'Страница не найдена или открывается отдельной ссылкой (экспорт/отчёт).', 'path' => $path], 404),
        };
    }

    private function senior(Request $request, callable $fn): JsonResponse|Response
    {
        if (! $request->user()?->isSenior()) {
            return response()->json(['message' => 'Недостаточно прав.'], 403);
        }

        return $fn();
    }

    private function deviceEdit(Request $sub, string $path): JsonResponse|Response
    {
        if (! preg_match('#^/devices/(\d+)/edit$#', $path, $m)) {
            return response()->json(['message' => 'Некорректный путь.'], 404);
        }
        $device = Device::query()->find((int) $m[1]);
        if (! $device) {
            return response()->json(['message' => 'Устройство не найдено.'], 404);
        }

        return app(DeviceController::class)->edit($sub, $device);
    }

    private function applicationShow(Request $sub, string $path): JsonResponse|Response
    {
        if (! preg_match('#^/applications/(\d+)$#', $path, $m)) {
            return response()->json(['message' => 'Некорректный путь.'], 404);
        }
        $application = Application::query()->find((int) $m[1]);
        if (! $application) {
            return response()->json(['message' => 'Заявка не найдена.'], 404);
        }

        return app(ApplicationController::class)->show($sub, $application, app(ExternalRequestDetailsFetcher::class));
    }
}
