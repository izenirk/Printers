<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Остатки «в работе / списан / утилизирован» по журналу transfer_operations.
 * Поле supplies.quanity (склад) по-прежнему ведётся приложением.
 */
final class SupplyBucketBalances
{
    /**
     * @param  list<int>  $supplyIds
     * @return array<int, array{at_work: int, written_off: int, disposed_of: int}>
     */
    public static function mapBySupplyId(array $supplyIds): array
    {
        $supplyIds = array_values(array_unique(array_filter(array_map('intval', $supplyIds), fn (int $id) => $id > 0)));
        if ($supplyIds === []) {
            return [];
        }

        $bucketNorm = "COALESCE(NULLIF(TRIM(source_bucket), ''), 'at_work')";

        $rows = DB::table('transfer_operations')
            ->select('id_supply')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN operation = \'at_work\' THEN quantity ELSE 0 END), 0)'.
                ' - COALESCE(SUM(CASE WHEN operation = \'written_off\' AND '.$bucketNorm." != 'stock' THEN quantity ELSE 0 END), 0) AS at_work"
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN operation = \'written_off\' THEN quantity ELSE 0 END), 0)'.
                ' - COALESCE(SUM(CASE WHEN operation = \'disposed_of\' THEN quantity ELSE 0 END), 0) AS written_off'
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN operation = \'disposed_of\' THEN quantity ELSE 0 END), 0) AS disposed_of'
            )
            ->whereIn('id_supply', $supplyIds)
            ->groupBy('id_supply')
            ->get();

        $out = [];
        foreach ($supplyIds as $id) {
            $out[$id] = ['at_work' => 0, 'written_off' => 0, 'disposed_of' => 0];
        }
        foreach ($rows as $row) {
            $sid = (int) $row->id_supply;
            $out[$sid] = [
                'at_work' => max(0, (int) $row->at_work),
                'written_off' => max(0, (int) $row->written_off),
                'disposed_of' => max(0, (int) $row->disposed_of),
            ];
        }

        return $out;
    }
}