<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Модель из справочника (устройство или расходник): название, производитель, тип и связи совместимости. */
class HardwareModel extends Model
{
    protected $table = 'hardware_models';

    protected $fillable = ['name', 'id_maker', 'id_type'];

    public function maker(): BelongsTo
    {
        return $this->belongsTo(Maker::class, 'id_maker');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(Type::class, 'id_type');
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class, 'id_model');
    }

    public function supplies(): HasMany
    {
        return $this->hasMany(Supply::class, 'id_model');
    }

    /** Совместимые модели расходников (текущая запись — модель устройства). */
    public function relatedModels(): BelongsToMany
    {
        return $this->belongsToMany(
            HardwareModel::class,
            'hardware_has_hardware',
            'id_model_device',
            'id_model_supplies'
        )->withTimestamps();
    }

    /** Совместимые модели устройств (текущая запись — модель расходника). */
    public function relatedDeviceModels(): BelongsToMany
    {
        return $this->belongsToMany(
            HardwareModel::class,
            'hardware_has_hardware',
            'id_model_supplies',
            'id_model_device'
        )->withTimestamps();
    }
}
