<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Кабинет/подразделение — место установки устройств (связь devices.id_cabinet). */
class Cabinet extends Model
{
    protected $fillable = ['name'];

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class, 'id_cabinet');
    }
}
