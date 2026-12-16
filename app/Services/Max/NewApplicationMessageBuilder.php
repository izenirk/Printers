<?php

namespace App\Services\Max;

use App\Models\Application;
use App\Services\ExternalMonitoring\ExternalRequestDetailsFetcher;
use App\Support\ExternalRequestPersonLabel;
use App\Support\ExternalRequestWorkType;

class NewApplicationMessageBuilder
{
    /**
     * @return array{text: string}
     */
    public function build(Application $application): array
    {
        $application->loadMissing(['user', 'device.cabinet']);

        $externalDetails = $this->resolveExternalDetails($application);

        $lines = [
            '**Новая заявка**',
            '',
            $this->identificationLine($application),
            'Статус: '.$application->statusLabel(),
        ];

        $initiator = $this->initiatorLine($application, $externalDetails);
        if ($initiator !== '') {
            $lines[] = 'Инициатор: '.$initiator;
        }

        $cabinet = $this->cabinetLine($application, $externalDetails);
        if ($cabinet !== '') {
            $lines[] = 'Кабинет: '.$cabinet;
        }

        $workType = $this->workTypeLine($application, $externalDetails);
        if ($workType !== '') {
            $lines[] = 'Тип работ: '.$workType;
        }

        return [
            'text' => implode("\n", $lines),
        ];
    }

    private function identificationLine(Application $application): string
    {
        if ($application->external_source === 'external_requests' && $application->external_id !== null) {
            return 'Заявка #'.$application->id.' · Внешняя #'.$application->external_id;
        }

        return 'Заявка #'.$application->id;
    }

    /**
     * @param  array<string, mixed>|null  $externalDetails
     */
    private function initiatorLine(Application $application, ?array $externalDetails): string
    {
        $stored = trim((string) ($application->external_initiator_name ?? ''));
        if ($stored !== '' && str_contains($stored, ' ')) {
            return $stored;
        }

        if ($externalDetails !== null) {
            $fromExternal = ExternalRequestPersonLabel::fromDetails($externalDetails, 'creator');
            if ($fromExternal !== '' && str_contains($fromExternal, ' ')) {
                return $fromExternal;
            }
        }

        if ($stored !== '') {
            return $stored;
        }

        if ($externalDetails !== null) {
            $fromExternal = ExternalRequestPersonLabel::fromDetails($externalDetails, 'creator');
            if ($fromExternal !== '') {
                return $fromExternal;
            }
        }

        if ($application->external_source === 'external_requests') {
            return '';
        }

        return $this->initiatorFromLocalUser($application);
    }

    /**
     * @param  array<string, mixed>|null  $externalDetails
     */
    private function cabinetLine(Application $application, ?array $externalDetails): string
    {
        if ($externalDetails !== null) {
            $names = $this->extractCabinetNamesFromExternalDetails($externalDetails);
            if ($names !== []) {
                return implode(', ', $names);
            }

            $fromData = $this->cabinetFromDataMap($externalDetails);
            if ($fromData !== '') {
                return $fromData;
            }
        }

        $cabinet = $application->device?->cabinet;
        $name = trim((string) ($cabinet?->name ?? ''));

        return $name;
    }

    /**
     * @param  array<string, mixed>|null  $externalDetails
     */
    private function workTypeLine(Application $application, ?array $externalDetails): string
    {
        if ($externalDetails !== null) {
            $fromExternal = $this->workTypeFromExternalDetails($externalDetails);
            if ($fromExternal !== '') {
                return $fromExternal;
            }

            $fromData = $this->workTypeFromDataMap($externalDetails);
            if ($fromData !== '') {
                return $fromData;
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function workTypeFromExternalDetails(array $details): string
    {
        $request = is_array($details['request'] ?? null) ? $details['request'] : $details;
        $layout = $this->resolveRequestLayout($request, $details);

        $category = $this->normalizeToString($layout['category'] ?? null);
        $title = $this->normalizeToString($layout['title'] ?? null);

        foreach ([$title, $category, trim($category.' '.$title)] as $candidate) {
            if ($candidate === '') {
                continue;
            }
            $canonical = ExternalRequestWorkType::normalizeToCanonical($candidate);
            if ($canonical !== null) {
                return $canonical;
            }
        }

        if ($title !== '') {
            return $title;
        }

        if ($category !== '') {
            return $category;
        }

        return '';
    }

    /**
     * Внешняя заявка: для MAX нужны кабинет/тип работ/ФИО — их нет, если GET ещё не готов.
     */
    public function lacksExternalSummary(Application $application): bool
    {
        if ($application->external_source !== 'external_requests' || ! is_numeric($application->external_id)) {
            return false;
        }

        $details = $this->resolveExternalDetails($application);
        if ($details === null) {
            return true;
        }

        return $this->cabinetLine($application, $details) === ''
            && $this->workTypeLine($application, $details) === '';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveExternalDetails(Application $application): ?array
    {
        if ($application->external_source !== 'external_requests' || ! is_numeric($application->external_id)) {
            return null;
        }

        $snapshotDetails = $this->detailsFromInboundSnapshot($application->external_inbound_snapshot);
        $apiDetails = $this->fetchExternalDetailsFromApi((int) $application->external_id);

        if ($apiDetails !== null && $snapshotDetails !== null) {
            return $this->mergeExternalDetails($snapshotDetails, $apiDetails);
        }

        return $apiDetails ?? $snapshotDetails;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchExternalDetailsFromApi(int $externalId): ?array
    {
        if (trim((string) config('monitoring_requests.fetch_request_url')) === ''
            || trim((string) config('monitoring_requests.fetch_request_token')) === '') {
            return null;
        }

        try {
            return app(ExternalRequestDetailsFetcher::class)->fetchById($externalId);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     * @return array<string, mixed>|null
     */
    private function detailsFromInboundSnapshot(?array $snapshot): ?array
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
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $overlay
     * @return array<string, mixed>
     */
    private function mergeExternalDetails(array $base, array $overlay): array
    {
        $merged = $overlay;

        foreach (['data'] as $topKey) {
            if (! isset($base[$topKey])) {
                continue;
            }
            if ($this->isEmptyMergeFragment($merged[$topKey] ?? null)) {
                $merged[$topKey] = $base[$topKey];
            }
        }
        if (isset($base['creator']) || isset($merged['creator'])) {
            $merged['creator'] = $this->mergePersonRecord(
                is_array($base['creator'] ?? null) ? $base['creator'] : [],
                is_array($merged['creator'] ?? null) ? $merged['creator'] : [],
            );
        }

        if (isset($base['request_layout']) || isset($merged['request_layout'])) {
            $merged['request_layout'] = $this->mergeRequestLayout(
                is_array($base['request_layout'] ?? null) ? $base['request_layout'] : [],
                is_array($merged['request_layout'] ?? null) ? $merged['request_layout'] : [],
            );
        }

        $baseRequest = is_array($base['request'] ?? null) ? $base['request'] : [];
        $mergedRequest = is_array($merged['request'] ?? null) ? $merged['request'] : [];
        foreach (['data'] as $requestKey) {
            if (! isset($baseRequest[$requestKey])) {
                continue;
            }
            if ($this->isEmptyMergeFragment($mergedRequest[$requestKey] ?? null)) {
                $mergedRequest[$requestKey] = $baseRequest[$requestKey];
            }
        }
        if (isset($baseRequest['creator']) || isset($mergedRequest['creator'])) {
            $mergedRequest['creator'] = $this->mergePersonRecord(
                is_array($baseRequest['creator'] ?? null) ? $baseRequest['creator'] : [],
                is_array($mergedRequest['creator'] ?? null) ? $mergedRequest['creator'] : [],
            );
        }
        if (isset($baseRequest['request_layout']) || isset($mergedRequest['request_layout'])) {
            $mergedRequest['request_layout'] = $this->mergeRequestLayout(
                is_array($baseRequest['request_layout'] ?? null) ? $baseRequest['request_layout'] : [],
                is_array($mergedRequest['request_layout'] ?? null) ? $mergedRequest['request_layout'] : [],
            );
        }
        if ($mergedRequest !== []) {
            $merged['request'] = $mergedRequest;
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $overlay
     * @return array<string, mixed>
     */
    private function mergeRequestLayout(array $base, array $overlay): array
    {
        $merged = $overlay;
        foreach (['cabinet', 'title', 'category'] as $key) {
            if ($this->isEmptyMergeFragment($merged[$key] ?? null) && ! $this->isEmptyMergeFragment($base[$key] ?? null)) {
                $merged[$key] = $base[$key];
            }
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $overlay
     * @return array<string, mixed>
     */
    private function mergePersonRecord(array $base, array $overlay): array
    {
        $baseLabel = ExternalRequestPersonLabel::fromPerson($base);
        $overlayLabel = ExternalRequestPersonLabel::fromPerson($overlay);

        if ($baseLabel !== '' && str_contains($baseLabel, ' ') && ! str_contains($overlayLabel, ' ')) {
            return array_merge($overlay, $base);
        }

        if ($overlayLabel !== '') {
            return $overlay;
        }

        return $base;
    }

    private function isEmptyMergeFragment(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_array($value) && $value === []) {
            return true;
        }
        if (is_string($value) && trim($value) === '') {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function cabinetFromDataMap(array $details): string
    {
        $data = $this->extractDataMap($details);
        foreach (['Кабинет', 'кабинет', 'Cabinet', 'cabinet', 'Номер кабинета'] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $value = $this->normalizeToString($data[$key]);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function workTypeFromDataMap(array $details): string
    {
        $data = $this->extractDataMap($details);
        foreach (['Тип работ', 'тип работ', 'Тип', 'Категория', 'category'] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $value = $this->normalizeToString($data[$key]);
            if ($value !== '') {
                return $this->normalizeWorkTypeLabel($value);
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function resolveRequestLayout(array $request, array $details): array
    {
        $nested = is_array($request['request_layout'] ?? null) ? $request['request_layout'] : [];
        if (! $this->isEmptyMergeFragment($nested)) {
            return $nested;
        }

        $top = is_array($details['request_layout'] ?? null) ? $details['request_layout'] : [];

        return $top;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    private function extractDataMap(array $details): array
    {
        $request = is_array($details['request'] ?? null) ? $details['request'] : $details;
        $data = $request['data'] ?? $details['data'] ?? null;

        return is_array($data) ? $data : [];
    }

    private function normalizeWorkTypeLabel(string $value): string
    {
        return ExternalRequestWorkType::normalizeToCanonical($value) ?? $value;
    }

    /**
     * @param  array<string, mixed>  $details
     * @return list<string>
     */
    private function extractCabinetNamesFromExternalDetails(array $details): array
    {
        $request = is_array($details['request'] ?? null) ? $details['request'] : $details;
        $layout = $this->resolveRequestLayout($request, $details);

        $cabinet = $layout['cabinet'] ?? $request['cabinet'] ?? $details['cabinet'] ?? null;
        if ($cabinet === null) {
            return [];
        }

        $names = [];
        $pushName = function (mixed $item) use (&$names): void {
            if (! is_array($item)) {
                return;
            }
            $name = trim((string) ($item['name'] ?? $item['title'] ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
        };

        if (is_array($cabinet)) {
            $keys = array_keys($cabinet);
            $isList = $keys === range(0, count($cabinet) - 1);
            if ($isList) {
                foreach ($cabinet as $item) {
                    $pushName($item);
                }
            } else {
                $pushName($cabinet);
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    private function initiatorFromLocalUser(Application $application): string
    {
        $user = $application->user;
        if ($user === null) {
            return '';
        }

        $fullName = trim((string) $user->full_name);
        $login = trim((string) $user->login);

        if ($fullName !== '' && $login !== '') {
            return $fullName.' ('.$login.')';
        }

        return $fullName !== '' ? $fullName : $login;
    }

    private function normalizeToString(mixed $value): string
    {
        if (is_string($value) || is_numeric($value)) {
            return trim((string) $value);
        }

        if (is_array($value)) {
            foreach (['name', 'title', 'label', 'value'] as $key) {
                if (isset($value[$key]) && (is_string($value[$key]) || is_numeric($value[$key]))) {
                    $s = trim((string) $value[$key]);
                    if ($s !== '') {
                        return $s;
                    }
                }
            }
        }

        return '';
    }
}
