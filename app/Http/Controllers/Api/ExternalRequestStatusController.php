<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\ExternalRequestStatusEvent;
use App\Support\ExternalRequestStatusCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Приём callback по статусу (тест/служебный контур). request_id — внешний id заявки или локальный id (см. поиск).
 * Источник истины для разбора: status_id / status_code; русский status — совместимость и отображение.
 */
class ExternalRequestStatusController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $expectedToken = (string) config('monitoring_requests.incoming_token');
        if ($expectedToken === '') {
            return response()->json(['message' => 'Incoming integration token is not configured.'], 503);
        }

        $sentToken = $this->extractToken($request);
        if ($sentToken === null || ! hash_equals($expectedToken, $sentToken)) {
            Log::warning('external_requests.status.unauthorized', [
                'ip' => $request->ip(),
                'request_id' => $request->input('request_id'),
            ]);

            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $validator = Validator::make($request->all(), [
            'request_id' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'string', 'max:255'],
            'status_code' => ['nullable', 'string', 'max:64'],
            'status_id' => ['nullable', 'integer', 'min:1', 'max:30'],
            'login' => ['nullable', 'string', 'max:191'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'completion_comment' => ['nullable', 'string', 'max:2000'],
            'event_id' => ['nullable', 'string', 'max:191'],
            'event_time' => ['nullable', 'date'],
            // Служебное поле партнёра (напр. тип события на стороне СМиУОТ); на маппинг статуса не влияет.
            'event' => ['nullable', 'string', 'max:128'],
        ]);
        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation error.',
                'errors' => $validator->errors(),
            ], 422);
        }
        $data = $validator->validated();

        $normalizedStatus = $this->resolveNormalizedStatus($data);
        if ($normalizedStatus === null) {
            return response()->json([
                'message' => 'Unsupported status value.',
                'errors' => ['status' => ['Допустимы: в работе (id 5), возвращена в работу (id 9), на проверке выполненной работы (id 7), выполнена (id 8) и синонимы в status / status_code.']],
            ], 422);
        }

        if ($normalizedStatus === 'in_progress' && trim((string) ($data['login'] ?? '')) === '') {
            return response()->json([
                'message' => 'Validation error.',
                'errors' => ['login' => ['Для перевода в работу укажите login.']],
            ], 422);
        }

        $application = $this->resolveApplication((int) $data['request_id']);
        if (! $application) {
            return response()->json([
                'message' => 'Application not found.',
                'errors' => ['request_id' => ['Заявка с таким request_id не найдена.']],
            ], 422);
        }

        $eventId = isset($data['event_id']) ? trim((string) $data['event_id']) : '';
        if ($eventId !== '') {
            $already = ExternalRequestStatusEvent::query()->where('event_id', $eventId)->exists();
            if ($already) {
                return response()->json([
                    'message' => 'Event already applied.',
                    'already_applied' => true,
                ]);
            }
        }

        $wasInProgress = ExternalRequestStatusEvent::query()
            ->where('request_id', $application->id)
            ->where('normalized_status', 'in_progress')
            ->exists();
        $hasWorkState = in_array((string) $application->status, ['at_work', 'returned_to_work', 'completed'], true);
        $needsPriorWork = in_array($normalizedStatus, ['on_completed_work_review', 'completed'], true);
        if ($needsPriorWork && ! $wasInProgress && ! $hasWorkState) {
            return response()->json([
                'message' => 'Invalid status transition.',
                'errors' => ['status' => ['Сначала должна быть зафиксирована стадия «в работе» (in_progress).']],
            ], 422);
        }

        if ($normalizedStatus === 'in_progress') {
            $application->update(['status' => 'at_work']);
        } elseif ($normalizedStatus === 'returned_to_work') {
            $reason = trim((string) ($data['comment'] ?? ''));
            if ($reason === '') {
                $reason = trim((string) ($data['completion_comment'] ?? ''));
            }
            // Внешняя система вернула заявку в работу — отдельный локальный статус, причина на карточке.
            $application->update([
                'status' => 'returned_to_work',
                'completion_comment' => null,
                'return_to_work_reason' => $reason !== '' ? $reason : null,
            ]);
        } else {
            $commentText = trim((string) ($data['completion_comment'] ?? ''));
            if ($commentText === '') {
                $commentText = trim((string) ($data['comment'] ?? ''));
            }
            $updates = ['status' => 'completed'];
            if ($commentText !== '') {
                $updates['completion_comment'] = $commentText;
            }
            $application->update($updates);
        }

        if ($eventId !== '') {
            $eventComment = trim((string) ($data['comment'] ?? ''));
            if ($eventComment === '') {
                $eventComment = trim((string) ($data['completion_comment'] ?? ''));
            }
            ExternalRequestStatusEvent::query()->create([
                'request_id' => $application->id,
                'event_id' => $eventId,
                'normalized_status' => $normalizedStatus,
                'comment' => $eventComment !== '' ? $eventComment : null,
                'event_time' => ! empty($data['event_time']) ? Carbon::parse((string) $data['event_time']) : null,
            ]);
        }

        $partnerEvent = isset($data['event']) ? trim((string) $data['event']) : '';
        Log::info('external_requests.status.applied', [
            'request_id' => $application->id,
            'status' => $normalizedStatus,
            'event_id' => $eventId !== '' ? $eventId : null,
            'event' => $partnerEvent !== '' ? $partnerEvent : null,
        ]);

        $entry = match ($normalizedStatus) {
            'in_progress' => ExternalRequestStatusCatalog::entryById(5),
            'returned_to_work' => ExternalRequestStatusCatalog::entryById(9),
            'on_completed_work_review' => ExternalRequestStatusCatalog::entryById(7),
            'completed' => ExternalRequestStatusCatalog::entryById(8),
            default => null,
        };

        return response()->json([
            'message' => 'Status applied.',
            'already_applied' => false,
            'request_id' => $application->id,
            'status' => $entry['label_ru'] ?? $normalizedStatus,
            'status_code' => $entry['status_code'] ?? null,
            'status_id' => $entry['status_id'] ?? null,
            'normalized' => $normalizedStatus,
        ]);
    }

    private function resolveApplication(int $requestId): ?Application
    {
        $byExternal = Application::query()
            ->where('external_source', 'external_requests')
            ->where('external_id', $requestId)
            ->first();
        if ($byExternal) {
            return $byExternal;
        }

        return Application::query()->find($requestId);
    }

    private function extractToken(Request $request): ?string
    {
        $xToken = $request->header('X-Integration-Token');
        if (is_string($xToken) && trim($xToken) !== '') {
            return trim($xToken);
        }

        $auth = (string) $request->header('Authorization', '');
        if (preg_match('/^Bearer\\s+(.+)$/i', $auth, $m) === 1) {
            return trim((string) ($m[1] ?? ''));
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveNormalizedStatus(array $data): ?string
    {
        $event = isset($data['event']) ? trim((string) $data['event']) : '';
        if ($event === 'admin_return_to_work') {
            return 'returned_to_work';
        }

        $id = isset($data['status_id']) ? (int) $data['status_id'] : null;
        if ($id === 5) {
            return 'in_progress';
        }
        if ($id === 9) {
            return 'returned_to_work';
        }
        if ($id === 7) {
            return 'on_completed_work_review';
        }
        if ($id === 8) {
            return 'completed';
        }

        $codeRaw = isset($data['status_code']) ? strtolower(trim((string) $data['status_code'])) : '';
        $codeCompact = $codeRaw !== '' ? str_replace(['_', '-', ' '], '', $codeRaw) : '';

        if ($codeCompact === 'inprogress') {
            return 'in_progress';
        }
        if ($codeCompact === 'returnedtowork') {
            return 'returned_to_work';
        }
        if ($codeCompact === 'oncompletedworkreview') {
            return 'on_completed_work_review';
        }
        if ($codeCompact === 'completed' && $id !== 8) {
            return 'on_completed_work_review';
        }

        return $this->normalizeStatusString((string) $data['status']);
    }

    private function normalizeStatusString(string $raw): ?string
    {
        $value = mb_strtolower(trim($raw));
        $fold = preg_replace('/[^[:alnum:]_а-яё]+/u', '', $value);
        if ($fold === null || $fold === '') {
            return null;
        }

        if (in_array($fold, ['in_progress', 'inprogress', 'вработе'], true)) {
            return 'in_progress';
        }

        if (in_array($fold, [
            'returned_to_work',
            'returnedtowork',
            'возвращенавработу',
        ], true)) {
            return 'returned_to_work';
        }

        if (in_array($fold, [
            'on_completed_work_review',
            'oncompletedworkreview',
            'напроверкеныполненойработы',
            'напроверкеныполненнойработы',
        ], true)) {
            return 'on_completed_work_review';
        }

        // completed / done / «выполнена» в callback означают ожидание приёмки (id 7), не финальное id 8.
        if (in_array($fold, ['completed', 'done', 'выполнена'], true)) {
            return 'on_completed_work_review';
        }

        return null;
    }
}
