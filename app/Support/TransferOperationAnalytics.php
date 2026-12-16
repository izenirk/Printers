<?php

namespace App\Support;

use App\Models\Device;
use App\Models\TransferOperation;

/** Форматирование строк журнала операций для аналитики и экспорта. */
final class TransferOperationAnalytics
{
    /** Подписи операций для UI аналитики (отличаются от TransferOperation::OPERATIONS). */
    public const UI_OPERATION_LABELS = [
        'keeping' => 'Закупили',
        'at_work' => 'Выписан со склада',
        'written_off' => 'Списан',
        'disposed_of' => 'Утилизирован',
    ];

    public static function uiOperationLabel(string $operation): string
    {
        return self::UI_OPERATION_LABELS[$operation] ?? $operation;
    }

    public static function deviceLabel(?Device $device): string
    {
        if ($device === null) {
            return '—';
        }

        $cabinet = self::cabinetName($device);

        return self::deviceLabelShort($device).' — '.$cabinet;
    }

    public static function deviceLabelShort(?Device $device): string
    {
        if ($device === null) {
            return '—';
        }

        $model = $device->hardwareModel?->name ?? '—';
        $ip = $device->ip ?? '—';

        return "инв. {$device->inv}, {$model} ({$ip})";
    }

    public static function cabinetName(?Device $device): string
    {
        if ($device === null) {
            return '—';
        }

        return $device->cabinet?->name ?? '—';
    }

    public static function deviceLabelFromOperation(TransferOperation $op): string
    {
        $device = $op->application?->device;

        return $device ? self::deviceLabel($device) : '—';
    }

    public static function dateAndOperationLine(TransferOperation $op): string
    {
        $date = $op->created_at?->format('d.m.Y') ?? '—';
        $opLabel = self::uiOperationLabel((string) $op->operation);

        return "{$date} — {$opLabel}";
    }

    public static function applicationReference(TransferOperation $op): string
    {
        $externalId = $op->application?->external_id;
        if ($externalId !== null && $externalId !== '' && trim((string) $externalId) !== '') {
            return 'Заявка №'.trim((string) $externalId);
        }

        $localId = (int) ($op->id_application ?? 0);
        if ($localId > 0) {
            return "Заявка #{$localId}";
        }

        return '';
    }

    public static function applicationReferenceOrDash(TransferOperation $op): string
    {
        $ref = self::applicationReference($op);

        return $ref !== '' ? $ref : '—';
    }

    public static function reasonText(TransferOperation $op): string
    {
        $reason = trim((string) ($op->write_off_reason ?? ''));
        $appRef = self::applicationReference($op);

        if ($reason !== '' && $appRef !== '') {
            return $reason."\n".$appRef;
        }

        if ($reason !== '') {
            return $reason;
        }

        if ($appRef !== '') {
            return $appRef;
        }

        return '—';
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string, 4: int|string}
     */
    public static function exportRow(TransferOperation $op): array
    {
        $supplyName = $op->supply?->hardwareModel?->name ?? ('#'.$op->id_supply);
        $supplyCell = $supplyName.' (#'.$op->id_supply.')';

        return [
            CsvExcelExport::textCell($supplyCell),
            CsvExcelExport::textCell(self::dateAndOperationLine($op)),
            CsvExcelExport::textCell(self::deviceLabelFromOperation($op)),
            CsvExcelExport::textCell(self::reasonText($op)),
            (int) ($op->quantity ?? 0),
        ];
    }

    /**
     * @return list<string>
     */
    public static function suppliesEagerLoad(): array
    {
        return [
            'supply.hardwareModel.maker',
            'application.device.hardwareModel',
            'application.device.cabinet',
        ];
    }
}
