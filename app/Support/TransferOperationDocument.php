<?php

namespace App\Support;

use App\Models\TransferOperation;

/** Допустимые вложения к операциям над расходниками и ссылки на скачивание. */
class TransferOperationDocument
{
    public const ALLOWED_EXTENSIONS = ['pdf', 'csv', 'xlsx', 'xls'];

    public const VALIDATION_RULE = 'nullable|file|mimes:pdf,csv,xlsx,xls|max:10240';

    public static function extension(TransferOperation|string|null $source): ?string
    {
        $path = $source instanceof TransferOperation
            ? (string) ($source->document_path ?? '')
            : (string) ($source ?? '');

        if ($path === '') {
            return null;
        }

        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));

        return in_array($ext, self::ALLOWED_EXTENSIONS, true) ? $ext : null;
    }

    public static function isDownloadable(TransferOperation|string|null $source): bool
    {
        return self::extension($source) !== null;
    }

    public static function url(TransferOperation $op): ?string
    {
        if (! self::isDownloadable($op)) {
            return null;
        }

        return route('transfer-operations.document', $op);
    }

    public static function label(TransferOperation|string|null $source): ?string
    {
        return match (self::extension($source)) {
            'pdf' => 'PDF-документ',
            'csv' => 'CSV-документ',
            'xlsx', 'xls' => 'Excel-документ',
            default => null,
        };
    }

    public static function downloadFilename(TransferOperation $op): string
    {
        $ext = self::extension($op) ?? 'bin';

        return 'transfer-operation-'.$op->id.'.'.$ext;
    }
}
