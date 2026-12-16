<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Device;
use App\Models\User;
use App\Support\ExternalRequestPersonLabel;
use App\Support\ExternalRequestStatusCatalog;
use App\Support\ExternalRequestWorkType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/** Вебхук сервера заявок → СМиУОТ: создание/обновление заявки; event=admin_return_to_work — возврат в работу с comment. */
class ExternalRequestInboundController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $expectedToken = (string) config('monitoring_requests.requests_incoming_token');
        if ($expectedToken === '') {
            return response()->json(['message' => 'Incoming requests token is not configured.'], 503);
        }

        $auth = (string) $request->header('Authorization', '');
        if (preg_match('/^Bearer\\s+(.+)$/i', $auth, $m) !== 1 || ! hash_equals($expectedToken, trim((string) $m[1]))) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        if (trim((string) $request->input('event', '')) === 'admin_return_to_work') {
            return $this->handleAdminReturnToWork($request);
        }

        $validator = Validator::make($request->all(), [
            'request_id' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'string', 'max:255'],
            'status_code' => ['nullable', 'string', 'max:64'],
            'status_id' => ['nullable', 'integer', 'min:1', 'max:30'],
            'created_at' => ['nullable', 'date'],
            'registered_at' => ['nullable', 'date'],
            'display_date' => ['nullable', 'date'],
            'updated_at' => ['nullable', 'date'],
            'data' => ['nullable', 'array'],
            'request_layout_title' => ['nullable', 'string', 'max:255'],
            'request_layout' => ['nullable', 'array'],
            'creator' => ['nullable', 'array'],
            'user_assigner' => ['nullable', 'array'],
            'division_assigner' => ['nullable', 'array'],
        ]);
        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation error.',
                'errors' => $validator->errors(),
            ], 422);
        }
        $payload = $validator->validated();

        $application = Application::query()->firstOrNew([
            'external_source' => 'external_requests',
            'external_id' => (int) $payload['request_id'],
        ]);
        $isNew = ! $application->exists;

        if ($isNew) {
            $workTypeRaw = ExternalRequestWorkType::extractFromInboundPayload($payload);
            if ($workTypeRaw !== '' && ! ExternalRequestWorkType::isAccepted($workTypeRaw)) {
                return response()->json([
                    'message' => 'Work type is not accepted.',
                    'errors' => [
                        'request_layout.title' => [
                            'Допустимые типы работ: '
                            .implode(', ', ExternalRequestWorkType::acceptedLabelsForMessage()).'.',
                        ],
                    ],
                ], 422);
            }
        }

        $executorFromAssigner = $this->resolveExecutorFromUserAssigner($payload);

        $requestId = (int) $payload['request_id'];

        $canonical = $this->resolveCanonicalFromPayload($payload);
        if ($canonical !== null) {
            $localStatus = ExternalRequestStatusCatalog::webhookToLocalApplicationStatus($canonical['status_id']);
        } elseif ($application->exists) {
            $localStatus = (string) $application->status;
        } else {
            $localStatus = 'new';
        }

        $initiatorName = ExternalRequestPersonLabel::fromPerson(
            is_array($payload['creator'] ?? null) ? $payload['creator'] : null
        );

        $resolvedDeviceId = Device::resolveIdFromInboundPayload($payload);
        $fill = [
            'status' => $localStatus,
        ];
        if ($resolvedDeviceId !== null) {
            $fill['id_devices'] = $resolvedDeviceId;
        } elseif ($isNew) {
            $fill['id_devices'] = null;
        }
        if ($isNew) {
            $fill['id_users'] = $executorFromAssigner?->id;
        } elseif ($executorFromAssigner !== null) {
            $fill['id_users'] = $executorFromAssigner->id;
        }
        if ($initiatorName !== '') {
            $fill['external_initiator_name'] = $initiatorName;
        }

        $snapshot = $this->inboundSnapshotFromPayload($payload);
        if ($snapshot !== null) {
            $fill['external_inbound_snapshot'] = $snapshot;
        }

        $displayDate = $this->parseDisplayDateFromPayload($payload);
        if ($displayDate !== null) {
            $fill['display_date'] = $displayDate;
        }

        $application->fill($fill);
        $application->save();

        return response()->json([
            'message' => $isNew ? 'Application created.' : 'Application updated.',
            'id' => $application->id,
            'request_id' => $requestId,
            'upserted' => true,
        ], $isNew ? 201 : 200);
    }

    /**
     * Тот же URL, что и создание заявки: возврат в работу из сервера заявок с причиной в comment.
     */
    private function handleAdminReturnToWork(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'event' => ['required', 'string', 'max:64'],
            'request_id' => ['required', 'integer', 'min:1'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'assignee_login' => ['nullable', 'string', 'max:191'],
            'status' => ['nullable', 'string', 'max:255'],
            'status_code' => ['nullable', 'string', 'max:64'],
            'status_id' => ['nullable', 'integer', 'min:1', 'max:30'],
            'updated_at' => ['nullable', 'date'],
        ]);
        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation error.',
                'errors' => $validator->errors(),
            ], 422);
        }
        $payload = $validator->validated();

        $application = Application::query()
            ->where('external_source', 'external_requests')
            ->where('external_id', (int) $payload['request_id'])
            ->first();

        if (! $application) {
            return response()->json([
                'message' => 'Application not found.',
                'errors' => ['request_id' => ['Локальная заявка с таким request_id не найдена.']],
            ], 422);
        }

        $reason = trim((string) ($payload['comment'] ?? ''));

        $updates = [
            'status' => 'returned_to_work',
            'completion_comment' => null,
            'return_to_work_reason' => $reason !== '' ? $reason : null,
        ];

        $assigneeLogin = isset($payload['assignee_login']) ? trim((string) $payload['assignee_login']) : '';
        if ($assigneeLogin !== '') {
            $user = User::query()->where('login', $assigneeLogin)->first();
            if ($user) {
                $updates['id_users'] = $user->id;
            }
        }

        $application->update($updates);

        return response()->json([
            'message' => 'Return to work applied.',
            'id' => $application->id,
            'request_id' => (int) $payload['request_id'],
            'upserted' => true,
        ]);
    }

    /**
     * Фрагмент входящего webhook — для уведомлений до готовности GET /requests/{id}.
     *
     * @return array<string, mixed>|null
     */
    private function inboundSnapshotFromPayload(array $payload): ?array
    {
        $layoutTitle = isset($payload['request_layout_title']) ? trim((string) $payload['request_layout_title']) : '';
        $snapshot = array_filter([
            'creator' => is_array($payload['creator'] ?? null) ? $payload['creator'] : null,
            'user_assigner' => is_array($payload['user_assigner'] ?? null) ? $payload['user_assigner'] : null,
            'division_assigner' => is_array($payload['division_assigner'] ?? null) ? $payload['division_assigner'] : null,
            'request_layout_title' => $layoutTitle !== '' ? $layoutTitle : null,
            'request_layout' => is_array($payload['request_layout'] ?? null) ? $payload['request_layout'] : null,
            'registered_at' => isset($payload['registered_at']) ? (string) $payload['registered_at'] : null,
            'display_date' => isset($payload['display_date']) ? (string) $payload['display_date'] : null,
            'data' => is_array($payload['data'] ?? null) ? $payload['data'] : null,
        ], static fn ($value) => $value !== null);

        return $snapshot === [] ? null : $snapshot;
    }

    private function parseDisplayDateFromPayload(array $payload): ?string
    {
        if (! isset($payload['display_date'])) {
            return null;
        }

        try {
            return Carbon::parse((string) $payload['display_date'])->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveExecutorFromUserAssigner(array $payload): ?User
    {
        $login = $payload['user_assigner']['login'] ?? null;
        if (! is_string($login) && ! is_numeric($login)) {
            return null;
        }

        $normalized = trim((string) $login);
        if ($normalized === '') {
            return null;
        }

        return User::query()->where('login', $normalized)->first();
    }

    /**
     * Источник истины — status_id; при отсутствии — status_code. Русский status не используем для логики.
     *
     * @return array{status_id: int, status_code: string, label_ru: string}|null
     */
    private function resolveCanonicalFromPayload(array $payload): ?array
    {
        $id = isset($payload['status_id']) ? (int) $payload['status_id'] : null;
        $code = isset($payload['status_code']) ? trim((string) $payload['status_code']) : '';

        if ($id !== null && $id > 0) {
            $byId = ExternalRequestStatusCatalog::entryById($id);
            if ($byId !== null) {
                return $byId;
            }
        }

        if ($code !== '') {
            return ExternalRequestStatusCatalog::entryByCode($code);
        }

        return null;
    }
}
