<?php

namespace App\Services;

use App\Services\Mon\BrotherTonerService as MonBrotherTonerService;
use App\Services\Mon\CanonSnmpTonerService as MonCanonSnmpTonerService;
use App\Services\Mon\HpDesignJetInkService as MonHpDesignJetInkService;
use App\Services\Mon\SnmpAlertNormalizer;
use App\Services\Mon\XeroxSnmpTonerService as MonXeroxSnmpTonerService;

/**
 * Опрос уровня тонера/чернил для мониторинга (Brother / Xerox / HP DesignJet / Canon).
 *
 * @return array{toner: string|null, error: string|null, device_errors: array<int, array<string, mixed>>, pages_printed: int|null}
 */
class MonitoringTonerFetchService
{
    private const NETWORK_ERROR_TEXT = 'нет сети';

    public function __construct(
        protected MonBrotherTonerService $brotherToner,
        protected MonXeroxSnmpTonerService $xeroxToner,
        protected MonHpDesignJetInkService $hpDesignJetInk,
        protected MonCanonSnmpTonerService $canonToner,
        protected SnmpDeviceAlerts $snmpAlerts
    ) {}

    public function fetch(
        string $ip,
        string $model,
        string $username,
        string $password,
        string $community = 'public'
    ): array {
        if (! $this->isDeviceReachable($ip)) {
            return [
                'toner' => null,
                'error' => self::NETWORK_ERROR_TEXT,
                'device_errors' => [[
                    'code' => 'NETWORK',
                    'description' => self::NETWORK_ERROR_TEXT,
                    'severity' => 'critical',
                ]],
                'pages_printed' => null,
            ];
        }

        $m = mb_strtolower($model);
        $isXerox = str_contains($m, 'xerox');
        $isBrother = str_contains($m, 'brother');
        $isHpDesignJet = MonHpDesignJetInkService::isSupportedModel($model);
        $isCanon = MonCanonSnmpTonerService::isSupportedModel($model);

        if ($isCanon) {
            try {
                $this->canonToner->setCommunity($community);
                $levels = $this->canonToner->getLevels($ip, $model);
                $deviceErrors = $this->localizeDeviceErrors($this->snmpAlertsNormalized($ip, $community));
                if (! ($levels['toner_level_available'] ?? false)) {
                    $deviceErrors[] = [
                        'code' => 'CANON_TONER_LEVEL',
                        'description' => 'Принтер не сообщает процент тонера по SNMP (значение -2). На панели принтера: Сеть → Параметры SNMP → включите «Получать данные управления принтером с узла», затем нажмите «Обновить».',
                        'severity' => 'warning',
                    ];
                }

                return [
                    'toner' => $levels['summary'],
                    'error' => null,
                    'device_errors' => $deviceErrors,
                    'pages_printed' => $levels['pages_printed'] ?? null,
                ];
            } catch (\Throwable $e) {
                $snmpErrors = $this->snmpAlertsNormalized($ip, $community);
                if ($snmpErrors === []) {
                    $snmpErrors[] = [
                        'code' => 'CANON_SNMP',
                        'description' => $this->localizeErrorText($e->getMessage()),
                        'severity' => 'critical',
                    ];
                }

                return [
                    'toner' => null,
                    'error' => $this->localizeErrorText($e->getMessage()),
                    'device_errors' => $this->localizeDeviceErrors($snmpErrors),
                    'pages_printed' => null,
                ];
            }
        }

        if ($isHpDesignJet) {
            try {
                $this->hpDesignJetInk->setCommunity($community);
                $this->hpDesignJetInk->setCredentials($username, $password);
                $levels = $this->hpDesignJetInk->getLevels($ip, $model);

                return [
                    'toner' => $levels['summary'],
                    'error' => null,
                    'device_errors' => $this->localizeDeviceErrors($this->snmpAlertsNormalized($ip, $community)),
                    'pages_printed' => $levels['pages_printed'] ?? null,
                ];
            } catch (\Throwable $e) {
                $snmpErrors = $this->snmpAlertsNormalized($ip, $community);
                if ($snmpErrors === []) {
                    $snmpErrors[] = [
                        'code' => 'HP_DESIGNJET',
                        'description' => $this->localizeErrorText($e->getMessage()),
                        'severity' => 'critical',
                    ];
                }

                return [
                    'toner' => null,
                    'error' => $this->localizeErrorText($e->getMessage()),
                    'device_errors' => $this->localizeDeviceErrors($snmpErrors),
                    'pages_printed' => null,
                ];
            }
        }

        if ($isXerox) {
            try {
                $this->xeroxToner->setCommunity($community);
                $levels = $this->xeroxToner->getLevels($ip, $model);

                return [
                    'toner' => $levels['summary'],
                    'error' => null,
                    'device_errors' => $this->localizeDeviceErrors($this->snmpAlertsNormalized($ip, $community)),
                    'pages_printed' => $levels['pages_printed'] ?? null,
                ];
            } catch (\Throwable $e) {
                $snmpErrors = $this->snmpAlertsNormalized($ip, $community);
                if ($snmpErrors === []) {
                    $snmpErrors[] = [
                        'code' => 'XEROX_SNMP',
                        'description' => $this->localizeErrorText($e->getMessage()),
                        'severity' => 'critical',
                    ];
                }

                return [
                    'toner' => null,
                    'error' => $this->localizeErrorText($e->getMessage()),
                    'device_errors' => $this->localizeDeviceErrors($snmpErrors),
                    'pages_printed' => null,
                ];
            }
        }

        if (! $isBrother) {
            return [
                'toner' => null,
                'error' => 'Уровень тонера/чернил доступен для Brother (веб), Xerox, Canon и HP DesignJet.',
                'device_errors' => [],
                'pages_printed' => null,
            ];
        }

        try {
            $this->brotherToner->setCredentials($username, $password);
            $result = $this->brotherToner->getToner($ip, $community);

            $deviceErrors = $result['device_errors'] ?? [];
            foreach ($this->snmpAlertsNormalized($ip, $community) as $a) {
                $deviceErrors[] = ['code' => $a['code'], 'description' => $a['description'], 'severity' => $a['severity'] ?? ''];
            }

            return [
                'toner' => $result['toner'],
                'error' => $this->localizeErrorText((string) ($result['error'] ?? '')),
                'device_errors' => $this->localizeDeviceErrors($deviceErrors),
                'pages_printed' => $result['pages_printed'] ?? null,
            ];
        } catch (\Throwable $e) {
            return [
                'toner' => null,
                'error' => $this->localizeErrorText($e->getMessage()),
                'device_errors' => [],
                'pages_printed' => null,
            ];
        }
    }

    /**
     * @return array<int, array{code: int|string, description: string, severity: string}>
     */
    private function snmpAlertsNormalized(string $ip, string $community): array
    {
        $prevMs = $this->snmpAlerts->getTimeoutMs();
        try {
            $this->snmpAlerts->setTimeout(900);

            $raw = $this->snmpAlerts
                ->setCommunity($community)
                ->getAlerts($ip);

            return SnmpAlertNormalizer::normalizeDescriptions($raw);
        } catch (\Throwable) {
            return [];
        } finally {
            $this->snmpAlerts->setTimeout($prevMs);
        }
    }

    /**
     * Быстрая проверка доступности устройства по типичным портам принтеров.
     */
    private function isDeviceReachable(string $ip): bool
    {
        $host = trim($ip);
        if ($host === '') {
            return false;
        }

        $ports = [161, 80, 443, 9100];
        foreach ($ports as $port) {
            $errno = 0;
            $errstr = '';
            $socket = @stream_socket_client(
                "tcp://{$host}:{$port}",
                $errno,
                $errstr,
                0.8,
                STREAM_CLIENT_CONNECT
            );

            if (is_resource($socket)) {
                fclose($socket);

                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>>  $errors
     * @return array<int, array<string, mixed>>
     */
    private function localizeDeviceErrors(array $errors): array
    {
        $out = [];
        foreach ($errors as $error) {
            $description = (string) ($error['description'] ?? '');
            $error['description'] = $this->localizeErrorText($description);
            if (isset($error['severity'])) {
                $error['severity'] = $this->localizeSeverity((string) $error['severity']);
            }
            $out[] = $error;
        }

        return $out;
    }

    private function localizeSeverity(string $severity): string
    {
        $s = mb_strtolower(trim($severity));

        return match ($s) {
            'critical' => 'Критическая',
            'noncritical', 'non_critical', 'warning' => 'Предупреждение',
            'informational', 'info' => 'Информация',
            default => $severity,
        };
    }

    private function localizeErrorText(string $text): string
    {
        $s = trim($text);
        if ($s === '') {
            return $s;
        }

        $lower = mb_strtolower($s);

        if (str_contains($lower, 'no such host') || str_contains($lower, 'name or service not known')) {
            return 'Хост не найден';
        }
        if (str_contains($lower, 'connection refused')) {
            return 'Устройство отклонило подключение';
        }
        if (str_contains($lower, 'timed out') || str_contains($lower, 'timeout')) {
            return 'Превышено время ожидания ответа';
        }
        if (str_contains($lower, 'failed to open stream') || str_contains($lower, 'network is unreachable')) {
            return 'Нет сети';
        }
        if (str_contains($lower, 'http 401') || str_contains($lower, 'unauthorized')) {
            return 'Неверный логин или пароль';
        }
        if (str_contains($lower, 'http 403') || str_contains($lower, 'forbidden')) {
            return 'Доступ запрещён';
        }
        if (str_contains($lower, 'http 404')) {
            return 'Страница статуса не найдена';
        }
        if (str_contains($lower, 'warning appears, follow the connection instructions to accept the certificate')) {
            return 'Появилось предупреждение безопасности: следуйте инструкциям подключения и примите сертификат устройства.';
        }
        if (str_contains($lower, 'accept the certificate') || str_contains($lower, 'certificate')) {
            return 'Необходимо принять сертификат устройства в веб-интерфейсе принтера.';
        }
        if (str_contains($lower, 'paper jam')) {
            return 'Замятие бумаги';
        }
        if (str_contains($lower, 'cover open')) {
            return 'Открыта крышка';
        }
        if (str_contains($lower, 'out of paper') || str_contains($lower, 'no paper') || str_contains($lower, 'paper empty')) {
            return 'Нет бумаги';
        }
        if (str_contains($lower, 'replace toner') || str_contains($lower, 'toner empty')) {
            return 'Замените тонер';
        }
        if (str_contains($lower, 'low toner') || str_contains($lower, 'toner low')) {
            return 'Тонер заканчивается';
        }
        if (str_contains($lower, 'error')) {
            return 'Ошибка устройства';
        }
        if (str_contains($lower, 'warning')) {
            return 'Предупреждение устройства';
        }

        return $s;
    }
}
