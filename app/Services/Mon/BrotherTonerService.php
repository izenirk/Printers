<?php

namespace App\Services\Mon;

use App\Services\Mon\Concerns\ParsesBrotherStatusHtml;
use App\Services\Mon\Concerns\ReadsBrotherSnmpPageCount;
use App\Services\Mon\Concerns\SupportsPrinterHttpAuth;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Уровень тонера Brother через HTTP (status.html, img.tonerremain).
 */
class BrotherTonerService
{
    use ParsesBrotherStatusHtml;
    use ReadsBrotherSnmpPageCount;
    use SupportsPrinterHttpAuth;

    private const CONNECT_TIMEOUT_SEC = 2;

    /**
     * @return array{toner: string|null, error: string|null, device_errors: array<int, array{code: string, description: string}>, pages_printed: int|null}
     */
    public function getToner(string $ip, string $community = 'public'): array
    {
        $ip = trim($ip);
        if ($ip === '') {
            return ['toner' => null, 'error' => 'Не указан IP', 'device_errors' => [], 'pages_printed' => null];
        }

        $this->pageCountCommunity = $community;

        $urls = [
            "http://{$ip}/home/status.html",
            "http://{$ip}/general/status.html",
            "http://{$ip}/general/information.html",
        ];

        $responses = Http::pool(function (Pool $pool) use ($urls) {
            $pending = [];
            foreach ($urls as $url) {
                $req = $pool->timeout($this->timeout)->connectTimeout(self::CONNECT_TIMEOUT_SEC);
                if ($this->username !== '') {
                    $req = $req->withBasicAuth($this->username, $this->password);
                }
                $pending[] = $req->get($url);
            }

            return $pending;
        });

        $lastError = null;
        $lastHtml = '';
        $pagesPrinted = null;

        foreach ($urls as $i => $url) {
            try {
                $response = $responses[$i] ?? null;
                if ($response === null) {
                    $lastError = 'Нет ответа';

                    continue;
                }
                if ($response instanceof \Throwable) {
                    $lastError = $response->getMessage();

                    continue;
                }
                if (! $response instanceof Response) {
                    $lastError = 'Некорректный ответ устройства';

                    continue;
                }
                if (! $response->successful()) {
                    $lastError = 'HTTP '.$response->status();

                    continue;
                }

                $html = $response->body();
                $lastHtml = $html;
                if ($pagesPrinted === null) {
                    $pagesPrinted = $this->parsePrintedPagesFromBrotherHtml($html);
                }
                $toner = $this->parseTonerPercentFromBrotherHtml($html);
                if ($toner !== null) {
                    return [
                        'toner' => $toner,
                        'error' => null,
                        'device_errors' => $this->parseErrorsFromHtml($html),
                        'pages_printed' => $this->resolvePrintedPagesCount($ip, $pagesPrinted),
                    ];
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        if ($pagesPrinted === null && $lastHtml !== '') {
            $pagesPrinted = $this->parsePrintedPagesFromBrotherHtml($lastHtml);
        }

        return [
            'toner' => null,
            'error' => $lastError ?? 'Тонер не найден',
            'device_errors' => $lastHtml !== '' ? $this->parseErrorsFromHtml($lastHtml) : [],
            'pages_printed' => $this->resolvePrintedPagesCount($ip, $pagesPrinted),
        ];
    }

    private function resolvePrintedPagesCount(string $ip, ?int $fromHtml): ?int
    {
        if ($fromHtml !== null) {
            return $fromHtml;
        }
        if (! extension_loaded('snmp')) {
            return null;
        }

        return $this->getBrotherPrintedPagesCount($ip);
    }
}
