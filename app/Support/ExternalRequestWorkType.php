<?php

namespace App\Support;

/**
 * Допустимые типы работ входящих заявок с сервера заявок (request_layout.title и поля data).
 */
final class ExternalRequestWorkType
{
    public const LABEL_PRINT = 'Печать на принтере';

    public const LABEL_PRINTER_SERVICE = 'Обслуживание принтера';

    /** @var list<string> */
    private const LEGACY_LABELS = ['Печать', 'Принтер'];

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function extractFromInboundPayload(array $payload): string
    {
        $layoutTitle = self::normalizeScalar($payload['request_layout_title'] ?? null);
        if ($layoutTitle !== '') {
            return $layoutTitle;
        }

        $layout = is_array($payload['request_layout'] ?? null) ? $payload['request_layout'] : [];
        $title = self::normalizeScalar($layout['title'] ?? null);
        if ($title !== '') {
            return $title;
        }

        $category = self::normalizeScalar($layout['category'] ?? null);
        if ($category !== '') {
            return $category;
        }

        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        foreach (['Тип работ', 'тип работ', 'Тип', 'Категория', 'category'] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $value = self::normalizeScalar($data[$key]);
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    public static function isAccepted(string $raw): bool
    {
        return self::normalizeToCanonical($raw) !== null;
    }

    /**
     * Каноническое имя типа работ для уведомлений и отображения.
     */
    public static function normalizeToCanonical(string $raw): ?string
    {
        $haystack = mb_strtolower(trim($raw));
        if ($haystack === '') {
            return null;
        }

        $exact = [
            mb_strtolower(self::LABEL_PRINT) => self::LABEL_PRINT,
            mb_strtolower(self::LABEL_PRINTER_SERVICE) => self::LABEL_PRINTER_SERVICE,
            'печать' => self::LABEL_PRINT,
            'принтер' => self::LABEL_PRINTER_SERVICE,
        ];
        if (isset($exact[$haystack])) {
            return $exact[$haystack];
        }

        if (str_contains($haystack, 'печать на принтере')) {
            return self::LABEL_PRINT;
        }

        if (str_contains($haystack, 'обслуживание') && str_contains($haystack, 'принтер')) {
            return self::LABEL_PRINTER_SERVICE;
        }

        if (str_contains($haystack, 'печат') || str_contains($haystack, 'print')) {
            return self::LABEL_PRINT;
        }

        if (str_contains($haystack, 'принтер') || str_contains($haystack, 'орг')) {
            return self::LABEL_PRINTER_SERVICE;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function acceptedLabelsForMessage(): array
    {
        return array_values(array_unique([
            self::LABEL_PRINT,
            self::LABEL_PRINTER_SERVICE,
            ...self::LEGACY_LABELS,
        ]));
    }

    private static function normalizeScalar(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_scalar($value)) {
            return trim((string) $value);
        }
        if (! is_array($value)) {
            return '';
        }

        foreach (['name', 'title', 'label', 'value'] as $key) {
            if (isset($value[$key]) && is_scalar($value[$key])) {
                return trim((string) $value[$key]);
            }
        }

        return '';
    }
}
