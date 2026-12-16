<?php

namespace App\Jobs;

use App\Models\Application;
use App\Services\Max\MaxBotClient;
use App\Services\Max\MaxBotRecipientResolver;
use App\Services\Max\NewApplicationMessageBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class NotifyNewApplicationInMaxJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 8;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 15, 20, 30, 45, 60, 90];
    }

    public function __construct(
        public int $applicationId,
    ) {}

    public function handle(
        MaxBotClient $client,
        NewApplicationMessageBuilder $builder,
        MaxBotRecipientResolver $recipients,
    ): void {
        if (! $client->isConfigured()) {
            return;
        }

        $application = Application::query()->find($this->applicationId);
        if ($application === null || $application->status !== 'new') {
            return;
        }

        $notifyUserIds = $recipients->notifyUserIds();
        if ($notifyUserIds === []) {
            return;
        }

        if ($builder->lacksExternalSummary($application)) {
            if ($this->attempts() < $this->tries) {
                $this->release($this->backoff()[$this->attempts() - 1] ?? 30);

                return;
            }

            // Не отправляем урезанное сообщение без кабинета и типа работ.
            return;
        }

        $message = $builder->build($application);

        foreach ($notifyUserIds as $userId) {
            $client->sendMessageToUser(
                $userId,
                $message['text'],
            );
        }
    }
}
