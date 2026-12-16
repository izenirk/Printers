<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Производитель оборудования/расходников; к нему привязаны записи hardware_models. */
class Maker extends Model
{
    protected $fillable = ['name'];

    public function hardwareModels(): HasMany
    {
        return $this->hasMany(HardwareModel::class, 'id_maker');
    }
}
