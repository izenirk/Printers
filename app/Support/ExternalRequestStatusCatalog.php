<?php

namespace App\Support;

/**
 * Канон статусов сервера заявок (electron_request): status_id, status_code, русское имя в JSON.
 * Логику ветвления строить по id/code; строка status — для отображения и обратной совместимости.
 */
final class ExternalRequestStatusCatalog
{
    /** @var array<int, array{code: string, label_ru: string}> */
    private const BY_ID = [
        1 => ['code' => 'draft', 'label_ru' => 'Черновик'],
        2 => ['code' => 'created', 'label_ru' => 'Создана'],
        3 => ['code' => 'approved', 'label_ru' => 'Утверждена'],
        4 => ['code' => 'coordinated', 'label_ru' => 'Согласована'],
        5 => ['code' => 'in_progress', 'label_ru' => 'В работе'],
        6 => ['code' => 'returned_for_revision', 'label_ru' => 'Возвращена на исправления'],
        7 => ['code' => 'on_completed_work_review', 'label_ru' => 'На проверке выполненой работы'],
        8 => ['code' => 'completed', 'label_ru' => 'Выполнена'],
        9 => ['code' => 'returned_to_work', 'label_ru' => 'Возвращена в работу'],
        10 => ['code' => 'rejected', 'label_ru' => 'Отклонена'],
        11 => ['code' => 'pending_review_legacy', 'label_ru' => 'На согласовании'],
    ];

    /**
     * @return array{status_id: int, status_code: string, label_ru: string}|null
     */
    public static function entryById(int $id): ?array
    {
        if (! isset(self::BY_ID[$id])) {
            return null;
        }
        $row = self::BY_ID[$id];

        return [
            'status_id' => $id,
            'status_code' => $row['code'],
            'label_ru' => $row['label_ru'],
        ];
    }

    /**
     * @return array{status_id: int, status_code: string, label_ru: string}|null
     */
    public static function entryByCode(string $code): ?array
    {
        $code = strtolower(trim($code));
        foreach (self::BY_ID as $id => $row) {
            if ($row['code'] === $code) {
                return [
                    'status_id' => $id,
                    'status_code' => $row['code'],
                    'label_ru' => $row['label_ru'],
                ];
            }
        }

        return null;
    }

    /**
     * Локальный статус заявки в СМиУОТ при синхронизации из вебхука сервера заявок.
     * 7 — «на проверке» на стороне заявок: у нас заявка ещё не финально закрыта (8).
     */
    public static function webhookToLocalApplicationStatus(int $statusId): string
    {
        return match ($statusId) {
            5, 6, 7 => 'at_work',
            9 => 'returned_to_work',
            8 => 'completed',
            10 => 'completed',
            default => 'new',
        };
    }

    /**
     * Поля для исходящего POST на сервер заявок (русский status + коды).
     *
     * @return array{status: string, status_code: string, status_id: int}
     */
    public static function outboundInProgressPayload(): array
    {
        $e = self::entryById(5);

        return [
            'status' => $e['label_ru'],
            'status_code' => $e['status_code'],
            'status_id' => $e['status_id'],
        ];
    }

    /**
     * Завершили работы в поле; на сервере заявок выставляется current_status_id = 7, не 8.
     *
     * @return array{status: string, status_code: string, status_id: int}
     */
    public static function outboundWorkFinishedPendingReviewPayload(): array
    {
        $e = self::entryById(7);

        return [
            'status' => $e['label_ru'],
            'status_code' => $e['status_code'],
            'status_id' => $e['status_id'],
        ];
    }
}
