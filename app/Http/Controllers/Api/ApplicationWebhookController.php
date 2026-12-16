<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Внешний вебхук: создание/обновление заявки по JSON (опционально токен в заголовке). */
class ApplicationWebhookController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        // Опциональная защита: если задать APPLICATIONS_WEBHOOK_TOKEN в .env,
        // то webhook должен отправлять заголовок X-Webhook-Token.
        $expectedToken = env('APPLICATIONS_WEBHOOK_TOKEN');
        if ($expectedToken) {
            $sentToken = $request->header('X-Webhook-Token');
            if (! $sentToken || ! hash_equals((string) $expectedToken, (string) $sentToken)) {
                return response()->json(['message' => 'Unauthorized.'], 401);
            }
        }

        $payload = $request->all();

        $v = Validator::make($payload, [
            'name' => ['required', 'string', 'max:50'],
            'description' => ['required', 'string', 'max:255'],
            'work_type' => ['nullable', 'string', 'max:100'],
            'date' => ['required', 'date'],
            'date_report' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(Application::STATUSES)],
            'emp_description' => ['nullable', 'string', 'max:255'],

            'id_devices' => ['required', 'integer', 'exists:devices,id'],
            'id_users' => ['required', 'integer', 'exists:users,id'],
            'initiator_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        if ($v->fails()) {
            return response()->json([
                'message' => 'Validation error.',
                'errors' => $v->errors(),
            ], 422);
        }

        $data = $v->validated();

        $data['status'] = $data['status'] ?? 'at_work';
        $data['work_type'] = $data['work_type'] ?? null;
        $data['emp_description'] = $data['emp_description'] ?? '';
        $data['date_report'] = $data['date_report'] ?? $data['date'];
        $data['initiator_id'] = $data['initiator_id'] ?? null;

        $application = Application::create($data);

        return response()->json([
            'message' => 'Application created.',
            'id' => $application->id,
        ], 201);
    }
}
