<?php

namespace App\Models;

use App\Support\SupplyBucketBalances;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Расходник: остаток на складе (quanity); «в работе / списан / утилизирован» — из журнала transfer_operations. */
class Supply extends Model
{
    protected $fillable = [
        'quanity',
        'status_transfer', 'id_model', 'archived_at',
    ];

    protected $casts = [
        'archived_at' => 'datetime',
    ];

    /** @var array{at_work: int, written_off: int, disposed_of: int}|null */
    protected ?array $bucketBalanceOverride = null;

    /** @var array{at_work: int, written_off: int, disposed_of: int}|null */
    protected ?array $bucketBalanceResolved = null;

    protected $appends = [
        'quanity_at_work',
        'quanity_written_off',
        'quanity_disposed_of',
    ];

    const STATUS_TRANSFER = ['keeping', 'at_work', 'written_off', 'disposed_of'];

    public const STATUS_TRANSFER_LABELS = [
        'keeping' => 'Закупили',
        'at_work' => 'В работе',
        'written_off' => 'Списан',
        'disposed_of' => 'Утилизирован',
    ];

    public function statusTransferLabel(): string
    {
        return self::STATUS_TRANSFER_LABELS[$this->status_transfer] ?? (string) $this->status_transfer;
    }

    /**
     * Подставить заранее посчитанные «корзины» (например пакетным запросом для списка).
     *
     * @param  array{at_work: int, written_off: int, disposed_of: int}  $balances
     */
    public function mergeBucketBalances(array $balances): void
    {
        $this->bucketBalanceOverride = $balances;
        $this->bucketBalanceResolved = null;
    }

    /**
     * @param  iterable<int, self>  $supplies
     */
    public static function hydrateBucketBalancesForCollection(iterable $supplies): void
    {
        $list = collect($supplies);
        if ($list->isEmpty()) {
            return;
        }
        $map = SupplyBucketBalances::mapBySupplyId($list->pluck('id')->unique()->values()->all());
        foreach ($list as $s) {
            $s->mergeBucketBalances($map[(int) $s->id] ?? ['at_work' => 0, 'written_off' => 0, 'disposed_of' => 0]);
        }
    }

    /**
     * @return array{at_work: int, written_off: int, disposed_of: int}
     */
    private function resolveBucketBalances(): array
    {
        if ($this->bucketBalanceOverride !== null) {
            return $this->bucketBalanceOverride;
        }
        if ($this->bucketBalanceResolved === null && $this->exists) {
            $id = (int) $this->id;
            $this->bucketBalanceResolved = SupplyBucketBalances::mapBySupplyId([$id])[$id]
                ?? ['at_work' => 0, 'written_off' => 0, 'disposed_of' => 0];
        }

        return $this->bucketBalanceResolved ?? ['at_work' => 0, 'written_off' => 0, 'disposed_of' => 0];
    }

    public function getQuanityAtWorkAttribute(mixed $value): int
    {
        return (int) $this->resolveBucketBalances()['at_work'];
    }

    public function getQuanityWrittenOffAttribute(mixed $value): int
    {
        return (int) $this->resolveBucketBalances()['written_off'];
    }

    public function getQuanityDisposedOfAttribute(mixed $value): int
    {
        return (int) $this->resolveBucketBalances()['disposed_of'];
    }

    public function hardwareModel(): BelongsTo
    {
        return $this->belongsTo(HardwareModel::class, 'id_model');
    }

    public function transferOperations(): HasMany
    {
        return $this->hasMany(TransferOperation::class, 'id_supply');
    }

    public function applications(): BelongsToMany
    {
        return $this->belongsToMany(Application::class, 'applications_has_supplies', 'id_supply', 'id_application')
            ->withPivot('supplies_quanity');
    }

    public function getNameAttribute(): string
    {
        return $this->hardwareModel?->name ?? '—';
    }

    public function scopeNotArchived($query)
    {
        return $query->whereNull('archived_at');
    }

    public function scopeArchived($query)
    {
        return $query->whereNotNull('archived_at');
    }
}
