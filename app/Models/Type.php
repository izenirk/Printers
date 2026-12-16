<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Тип/категория модели (устройство или расходник — см. CATEGORY_*); используется в справочнике и фильтрах. */
class Type extends Model
{
    public const CATEGORY_DEVICE = 'device';

    /** Расходные материалы (значение в БД — supplies). */
    public const CATEGORY_SUPPLY = 'supplies';

    protected $fillable = ['name', 'category'];

    protected function casts(): array
    {
        return ['category' => 'string'];
    }

    public static function categoryLabel(string|int|bool $category): string
    {
        if ($category === self::CATEGORY_SUPPLY || $category === 1 || $category === '1' || $category === true) {
            return 'Расходный материал';
        }

        return 'Устройство';
    }

    public function hardwareModels(): HasMany
    {
        return $this->hasMany(HardwareModel::class, 'id_type');
    }
}
