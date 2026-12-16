<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Событие из внешней системы по заявке: нормализованный статус, комментарий, время (интеграция мониторинга). */
class ExternalRequestStatusEvent extends Model
{
    protected $fillable = [
        'request_id',
        'event_id',
        'normalized_status',
        'comment',
        'event_time',
    ];

    protected $casts = [
        'event_time' => 'datetime',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'request_id');
    }
}
