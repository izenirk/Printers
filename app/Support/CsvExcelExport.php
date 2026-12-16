<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Подготовка CSV для Excel на Windows (CP1251, sep=;, текстовые даты и длинные номера). */
final class CsvExcelExport
{
    private const EXCEL_CHARSET = 'Windows-1251';

    /** @param  resource  $stream */
    public function __construct(
        private $stream,
    ) {}

    /** @return resource */
    public static function openStream()
    {
        $stream = fopen('php://output', 'w');
        self::writeRawLine($stream, 'sep=;');

        return $stream;
    }

    public static function fromStream($stream): self
    {
        return new self($stream);
    }

    /**
     * @param  list<mixed>  $cells
     */
    public function writeRow(array $cells): void
    {
        $parts = [];
        foreach ($cells as $cell) {
            $parts[] = self::escapeField((string) $cell);
        }
        self::writeRawLine($this->stream, implode(';', $parts));
    }

    public function blankRow(): void
    {
        fwrite($this->stream, self::encode("\r\n"));
    }

    /**
     * @param  array<string, mixed>  $pairs
     */
    public function writeFilterBlock(array $pairs): void
    {
        foreach ($pairs as $label => $value) {
            $this->writeRow([(string) $label, self::textCell($value)]);
        }
    }

    /** Текстовая ячейка: Excel не превращает длинные числа в экспоненту. */
    public static function textCell(mixed $value): string
    {
        $s = trim((string) ($value ?? ''));

        return $s === '' ? '' : "\t".$s;
    }

    public static function dateCell(mixed $value, bool $withTime = false): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($value instanceof CarbonInterface) {
            $formatted = $value->format($withTime ? 'd.m.Y H:i' : 'd.m.Y');
        } else {
            try {
                $formatted = Carbon::parse((string) $value)->format($withTime ? 'd.m.Y H:i' : 'd.m.Y');
            } catch (\Throwable) {
                $formatted = trim((string) $value);
            }
        }

        return self::textCell($formatted);
    }

    /**
     * @return array<string, string>
     */
    public static function downloadHeaders(string $filename): array
    {
        return [
            'Content-Type' => 'text/csv; charset='.self::EXCEL_CHARSET,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];
    }

    /** Декодирование тела ответа в UTF-8 (для тестов). */
    public static function decodeBody(string $raw): string
    {
        if (str_starts_with($raw, "\xFF\xFE")) {
            return mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
        }
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            return substr($raw, 3);
        }

        $decoded = @iconv(self::EXCEL_CHARSET, 'UTF-8//IGNORE', $raw);

        return $decoded !== false ? $decoded : $raw;
    }

    /**
     * @param  resource  $stream
     */
    private static function writeRawLine($stream, string $line): void
    {
        fwrite($stream, self::encode($line."\r\n"));
    }

    private static function encode(string $text): string
    {
        $encoded = @iconv('UTF-8', self::EXCEL_CHARSET.'//IGNORE', $text);

        return $encoded !== false ? $encoded : $text;
    }

    private static function escapeField(string $field): string
    {
        if (
            str_contains($field, ';')
            || str_contains($field, '"')
            || str_contains($field, "\n")
            || str_contains($field, "\r")
        ) {
            return '"'.str_replace('"', '""', $field).'"';
        }

        return $field;
    }
}
