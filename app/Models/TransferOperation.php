<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Журнал операций с расходником: смена статуса/количества, привязка к заявке, опционально файл документа. */
class TransferOperation extends Model
{
    protected $table = 'transfer_operations';

    protected $fillable = [
        'id_supply',
        'id_application',
        'quantity',
        'quantity_delta',
        'operation',
        'source_bucket',
        'write_off_reason',
        'document_path',
    ];

    protected function casts(): array
    {
        return [
            'quantity_delta' => 'integer',
        ];
    }

    const OPERATIONS = [
        'keeping' => 'Закупили',
        'at_work' => 'В работе',
        'written_off' => 'Списан',
        'disposed_of' => 'Утилизирован',
    ];

    public function supply(): BelongsTo
    {
        return $this->belongsTo(Supply::class, 'id_supply');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'id_application');
    }
}
