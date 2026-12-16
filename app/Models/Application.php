<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Заявка: статус, устройство, исполнитель, расходники через pivot; поля внешней интеграции при необходимости. */
class Application extends Model
{
    protected $fillable = [
        'status', 'completion_comment', 'return_to_work_reason', 'id_devices', 'id_users',
        'emp_description', 'date_report',
        'external_source', 'external_id', 'external_initiator_name', 'external_inbound_snapshot',
        'display_date', 'file_path', 'file_name',
    ];

    protected function casts(): array
    {
        return [
            'external_inbound_snapshot' => 'array',
            'display_date' => 'date',
        ];
    }

    const STATUSES = ['new', 'at_work', 'returned_to_work', 'completed'];

    /** Статусы, в которых заявка в активной работе (не «Новая» и не финально «Выполнена»). */
    public const ACTIVE_WORK_STATUSES = ['at_work', 'returned_to_work'];

    public const STATUS_LABELS = [
        'new' => 'Новая',
        'at_work' => 'В работе',
        'returned_to_work' => 'Возвращена в работу',
        'completed' => 'Выполнена',
    ];

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? (string) $this->status;
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'id_devices');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_users');
    }

    public function supplies(): BelongsToMany
    {
        return $this->belongsToMany(Supply::class, 'applications_has_supplies', 'id_application', 'id_supply')
            ->withPivot('supplies_quanity');
    }

    /** События статусов из внешней интеграции (callback по заявке). */
    public function externalRequestStatusEvents(): HasMany
    {
        return $this->hasMany(ExternalRequestStatusEvent::class, 'request_id');
    }
}
