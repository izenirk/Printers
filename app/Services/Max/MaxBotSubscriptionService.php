<?php

namespace App\Services\Max;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class MaxBotSubscriptionService
{
    /**
     * Привязать MAX user_id к учётной записи СМиУОТ по логину (команда /subscribe).
     *
     * @return array{ok: bool, message: string}
     */
    public function subscribe(int $maxUserId, string $login): array
    {
        $login = trim($login);
        if ($login === '') {
            return [
                'ok' => false,
                'message' => 'Укажите логин: `/subscribe ваш_логин` (как при входе в СМиУОТ).',
            ];
        }

        $user = User::query()->where('login', $login)->first();
        if ($user === null) {
            return [
                'ok' => false,
                'message' => "Пользователь с логином «{$login}» не найден в СМиУОТ.",
            ];
        }

        if (config('max_bot.subscribe_seniors_only', true) && ! $user->isSenior()) {
            return [
                'ok' => false,
                'message' => 'Подписка на уведомления доступна только старшим (роль в СМиУОТ).',
            ];
        }

        DB::transaction(function () use ($maxUserId, $user): void {
            User::query()
                ->where('max_user_id', $maxUserId)
                ->where('id', '!=', $user->id)
                ->update(['max_user_id' => null]);

            $user->max_user_id = $maxUserId;
            $user->save();
        });

        return [
            'ok' => true,
            'message' => "Подписка оформлена для **{$user->full_name}** (логин: {$user->login}).\n\n".
                'Вы будете получать уведомления о **новых заявках** в личные сообщения MAX.',
        ];
    }

    public function unsubscribe(int $maxUserId): array
    {
        $user = User::query()->where('max_user_id', $maxUserId)->first();
        if ($user === null) {
            return [
                'ok' => false,
                'message' => 'Активная подписка не найдена.',
            ];
        }

        $user->max_user_id = null;
        $user->save();

        return [
            'ok' => true,
            'message' => 'Подписка отменена. Уведомления о новых заявках больше не приходят.',
        ];
    }
}
