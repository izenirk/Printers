<?php

namespace App\Services\Max;

use App\Models\User;

class MaxBotRecipientResolver
{
    /**
     * MAX user_id всех получателей уведомлений о новых заявках.
     *
     * @return list<int>
     */
    public function notifyUserIds(): array
    {
        $ids = config('max_bot.notify_user_ids', []);
        if (! is_array($ids)) {
            $ids = [];
        }

        $fromConfig = array_values(array_filter(array_map(
            static fn (mixed $id): int => (int) $id,
            $ids,
        ), static fn (int $id): bool => $id > 0));

        if (! config('max_bot.notify_subscribed_seniors', true)) {
            return array_values(array_unique($fromConfig));
        }

        $fromDb = User::query()
            ->where('role', true)
            ->whereNotNull('max_user_id')
            ->pluck('max_user_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->all();

        return array_values(array_unique([...$fromConfig, ...$fromDb]));
    }

    public function hasRecipients(): bool
    {
        return $this->notifyUserIds() !== [];
    }
}
