<?php

namespace App\Services\Mon\Concerns;

/**
 * Разбор status.html Brother: img.tonerremain / типовые сообщения об ошибках.
 */
trait ParsesBrotherStatusHtml
{
    private const BROTHER_TONER_IMG_MAX_HEIGHT = 50;

    /** @var array<string, list<string>> */
    private const BROTHER_ERROR_KEYWORDS = [
        'jam' => ['jam', 'замятие', 'paper jam'],
        'cover_open' => ['cover open', 'open the cover', 'крышка открыта', 'закройте крышку'],
        'no_paper' => ['out of paper', 'no paper', 'нет бумаги', 'закончилась бумага', 'add paper', 'paper empty', 'load paper', 'insert paper', 'paper tray empty', 'tray empty'],
        'toner_low' => ['toner low', 'low toner', 'тонер на исходе'],
        'toner_empty' => ['toner empty', 'replace toner', 'замените тонер'],
        'drum_life' => ['drum', 'drum life', 'барабан'],
        'error' => ['error', 'ошибка', 'warning', 'внимание', 'внимание!', 'attention'],
        'maintenance' => ['maintenance', 'обслуживание', 'call for repair'],
    ];

    /**
     * @return array<int, array{code: string, description: string}>
     */
    public function parseErrorsFromHtml(string $html): array
    {
        $lower = mb_strtolower($html);
        $errors = [];

        $statusReason = $this->extractBrotherStatusReason($html);
        if ($statusReason !== null) {
            $errors[] = [
                'code' => 'web_status',
                'description' => $statusReason,
            ];
        }

        foreach (self::BROTHER_ERROR_KEYWORDS as $code => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($lower, $kw)) {
                    $errors[] = [
                        'code' => $code,
                        'description' => $this->humanizeBrotherErrorCode($code),
                    ];
                    break;
                }
            }
        }

        $seen = [];
        $out = [];
        foreach ($errors as $e) {
            if (isset($seen[$e['code']])) {
                continue;
            }
            $seen[$e['code']] = true;
            $out[] = $e;
        }

        return $out;
    }

    private function extractBrotherStatusReason(string $html): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($html)) ?? '');
        if ($text === '') {
            return null;
        }

        $patterns = [
            '/(paper\s+jam[^.!?\n\r]*)/iu',
            '/(out\s+of\s+paper[^.!?\n\r]*)/iu',
            '/(no\s+paper[^.!?\n\r]*)/iu',
            '/(cover\s+open[^.!?\n\r]*)/iu',
            '/(replace\s+toner[^.!?\n\r]*)/iu',
            '/(low\s+toner[^.!?\n\r]*)/iu',
            '/(call\s+for\s+service[^.!?\n\r]*)/iu',
            '/(error[^.!?\n\r]{0,120})/iu',
            '/(warning[^.!?\n\r]{0,120})/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m) === 1) {
                $reason = trim($m[1]);
                if ($reason !== '') {
                    return mb_substr($reason, 0, 160);
                }
            }
        }

        return null;
    }

    private function humanizeBrotherErrorCode(string $code): string
    {
        return match ($code) {
            'jam' => 'Замятие бумаги',
            'cover_open' => 'Открыта крышка',
            'no_paper' => 'Нет бумаги',
            'toner_low' => 'Тонер заканчивается',
            'toner_empty' => 'Тонер пуст',
            'drum_life' => 'Барабан',
            'error' => 'Ошибка устройства',
            'maintenance' => 'Требуется обслуживание',
            default => $code,
        };
    }

    private function parseTonerPercentFromBrotherHtml(string $html): ?string
    {
        if ($html === '') {
            return null;
        }

        if (preg_match('/<img\s[^>]*class="[^"]*tonerremain[^"]*"[^>]*height="(\d+)"[^>]*>/i', $html, $m)) {
            $height = (int) $m[1];
        } elseif (preg_match('/<img\s[^>]*height="(\d+)"[^>]*class="[^"]*tonerremain[^"]*"/i', $html, $m)) {
            $height = (int) $m[1];
        } else {
            return null;
        }

        if ($height < 0) {
            return null;
        }

        $percent = (int) round(($height / self::BROTHER_TONER_IMG_MAX_HEIGHT) * 100);

        return max(0, min(100, $percent)).'%';
    }

    /**
     * Счётчик страниц из status.html Brother (веб-интерфейс).
     */
    public function parsePrintedPagesFromBrotherHtml(string $html): ?int
    {
        if ($html === '') {
            return null;
        }

        $patterns = [
            '/page\s*counter\s*:\s*(\d+)/iu',
            '/page\s*counter\s*[:：]?\s*([\d\s]+)/iu',
            '/total\s*(?:pages?|impressions?)\s*:\s*(\d+)/iu',
            '/total\s*(?:pages?|impressions?)\s*[:：]?\s*([\d\s]+)/iu',
            '/pages?\s*printed\s*:\s*(\d+)/iu',
            '/сч[её]тчик\s*страниц\s*:\s*(\d+)/iu',
            '/сч[её]тчик\s*страниц\s*[:：]?\s*([\d\s]+)/iu',
            '/напечатан[оаы]?\s*(?:страниц)?\s*:\s*(\d+)/iu',
            '/всего\s*страниц\s*:\s*(\d+)/iu',
        ];

        $plain = preg_replace('/\s+/u', ' ', strip_tags($html)) ?? '';
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $plain, $m) === 1) {
                $digits = preg_replace('/\D/', '', $m[1]) ?? '';
                if ($digits !== '') {
                    return (int) $digits;
                }
            }
        }

        if (preg_match_all(
            '/<(?:dt|th|td|label|span)[^>]*>\s*(?:page\s*counter|total\s*pages?|сч[её]тчик\s*страниц)\s*<\/(?:dt|th|td|label|span)>\s*<(?:dd|td|span)[^>]*>\s*([\d\s]+)/iu',
            $html,
            $matches,
            PREG_SET_ORDER
        )) {
            foreach ($matches as $m) {
                $digits = preg_replace('/\D/', '', $m[1]) ?? '';
                if ($digits !== '') {
                    return (int) $digits;
                }
            }
        }

        return null;
    }
}
