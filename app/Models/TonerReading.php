<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Сохранённый снимок уровней тонера с устройства — для дашборда и аналитики. */
class TonerReading extends Model
{
    protected $fillable = [
        'device_id',
        'ip',
        'model_label',
        'summary',
        'pages_printed',
        'levels',
    ];

    protected $appends = [
        'pages_printed_resolved',
    ];

    protected function casts(): array
    {
        return [
            'levels' => 'array',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /**
     * Счётчик страниц: колонка БД или legacy в JSON levels.
     */
    public function getPagesPrintedResolvedAttribute(): ?int
    {
        if ($this->pages_printed !== null) {
            return (int) $this->pages_printed;
        }
        $levels = $this->levels;
        if (! is_array($levels)) {
            return null;
        }
        $fromLevels = $levels['pages_printed'] ?? null;
        if ($fromLevels === null || $fromLevels === '') {
            return null;
        }

        return (int) $fromLevels;
    }
}
