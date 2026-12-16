<?php

namespace App\Support;

use App\Models\Application;
use Carbon\Carbon;

/** Инициатор и тип работ заявки из snapshot, локальных users и API сервера заявок. */
final class ApplicationAnalyticsPresenter
{
    public const CATEGORY_PRINT = 'print';

    public const CATEGORY_SERVICE = 'service';

    public const CATEGORY_OTHER = 'other';

    public function initiatorLabel(
        Application $application,
        array $userNamesByLogin = [],
        ?array $externalDetails = null,
    ): string {
        if ($externalDetails !== null) {
            foreach (['creator', 'user_creator'] as $key) {
                $fioFromApi = ExternalRequestPersonLabel::fioFromDetails($externalDetails, $key);
                if ($fioFromApi !== '') {
                    return $fioFromApi;
                }
            }
        }

        $snapshot = $application->external_inbound_snapshot;
        $creator = is_array($snapshot['creator'] ?? null) ? $snapshot['creator'] : null;

        $fioFromSnapshot = ExternalRequestPersonLabel::fioFromPerson($creator);
        if ($fioFromSnapshot !== '') {
            return $fioFromSnapshot;
        }

        $fioFromSnapshotData = $this->fioFromSnapshotData($snapshot);
        if ($fioFromSnapshotData !== '') {
            return $fioFromSnapshotData;
        }

        $stored = trim((string) ($application->external_initiator_name ?? ''));

        $parsedFio = $this->fioFromStoredLabel($stored);
        if ($parsedFio !== '') {
            return $parsedFio;
        }

        $login = ExternalRequestPersonLabel::loginFromPerson($creator);
        if ($login === '' && $stored !== '' && ! str_contains($stored, ' ')) {
            $login = $stored;
        }

        if ($login !== '') {
            $fromUser = $userNamesByLogin[mb_strtolower($login)] ?? '';
            if ($fromUser !== '') {
                return $fromUser;
            }
        }

        if ($stored !== '' && ! str_contains($stored, ' ')) {
            $fromUser = $userNamesByLogin[mb_strtolower($stored)] ?? '';
            if ($fromUser !== '') {
                return $fromUser;
            }
        }

        if ($stored !== '') {
            return $stored;
        }

        return '—';
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     */
    private function fioFromSnapshotData(?array $snapshot): string
    {
        if (! is_array($snapshot)) {
            return '';
        }

        $data = is_array($snapshot['data'] ?? null) ? $snapshot['data'] : [];
        foreach (['Инициатор', 'инициатор', 'ФИО', 'фио', 'Ф.И.О.', 'Фамилия имя отчество'] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $value = $this->normalizeScalar($data[$key]);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function fioFromStoredLabel(string $stored): string
    {
        if ($stored === '') {
            return '';
        }

        if (preg_match('/^(.+?)\\s*\\([^)]+\\)\\s*$/u', $stored, $matches) === 1) {
            $name = trim($matches[1]);

            return $name !== '' ? $name : '';
        }

        if (str_contains($stored, ' ')) {
            return $stored;
        }

        return '';
    }

    /**
     * @return array{category: string, label: string}
     */
    public function workTypeInfo(Application $application): array
    {
        $snapshot = $application->external_inbound_snapshot;
        $raw = is_array($snapshot) ? ExternalRequestWorkType::extractFromInboundPayload($snapshot) : '';

        if ($raw === '') {
            $details = $this->detailsFromSnapshot($snapshot);
            if ($details !== null) {
                $raw = $this->workTypeFromDetails($details);
            }
        }

        $canonical = $raw !== '' ? ExternalRequestWorkType::normalizeToCanonical($raw) : null;

        if ($canonical === ExternalRequestWorkType::LABEL_PRINT) {
            return ['category' => self::CATEGORY_PRINT, 'label' => $canonical];
        }

        if ($canonical === ExternalRequestWorkType::LABEL_PRINTER_SERVICE) {
            return ['category' => self::CATEGORY_SERVICE, 'label' => $canonical];
        }

        return ['category' => self::CATEGORY_OTHER, 'label' => $raw !== '' ? $raw : '—'];
    }

    public function applicationDate(Application $application): Carbon
    {
        if ($application->display_date !== null) {
            return $application->display_date->copy()->startOfDay();
        }

        return ($application->created_at ?? now())->copy()->startOfDay();
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     * @return array<string, mixed>|null
     */
    private function detailsFromSnapshot(?array $snapshot): ?array
    {
        if ($snapshot === null || $snapshot === []) {
            return null;
        }

        $out = [];
        if (is_array($snapshot['creator'] ?? null)) {
            $out['request'] = ['creator' => $snapshot['creator']];
        }
        if (is_array($snapshot['request_layout'] ?? null)) {
            $out['request_layout'] = $snapshot['request_layout'];
        }
        if (is_array($snapshot['data'] ?? null)) {
            $out['request'] = is_array($out['request'] ?? null) ? $out['request'] : [];
            $out['request']['data'] = $snapshot['data'];
        }

        return $out === [] ? null : $out;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function workTypeFromDetails(array $details): string
    {
        $request = is_array($details['request'] ?? null) ? $details['request'] : $details;
        $layout = is_array($request['request_layout'] ?? null)
            ? $request['request_layout']
            : (is_array($details['request_layout'] ?? null) ? $details['request_layout'] : []);

        foreach ([
            $this->normalizeScalar($layout['title'] ?? null),
            $this->normalizeScalar($layout['category'] ?? null),
        ] as $candidate) {
            if ($candidate === '') {
                continue;
            }
            $canonical = ExternalRequestWorkType::normalizeToCanonical($candidate);
            if ($canonical !== null) {
                return $canonical;
            }
        }

        $data = is_array($request['data'] ?? null) ? $request['data'] : (is_array($details['data'] ?? null) ? $details['data'] : []);
        foreach (['Тип работ', 'тип работ', 'Тип', 'Категория', 'category'] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $value = $this->normalizeScalar($data[$key]);
            if ($value !== '') {
                return ExternalRequestWorkType::normalizeToCanonical($value) ?? $value;
            }
        }

        return '';
    }

    private function normalizeScalar(mixed $value): string
    {
        if ($value === null || ! is_scalar($value)) {
            return '';
        }

        return trim((string) $value);
    }
}
