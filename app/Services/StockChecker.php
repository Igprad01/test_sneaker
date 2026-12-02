<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class StockChecker
{
    public function parseWib(string $value): ?Carbon
    {
        try {
            $date = Carbon::createFromFormat('Y-m-d H:i:s', $value);
        } catch (Throwable) {
            return null;
        }

        if ($date->format('Y-m-d H:i:s') !== $value) {
            return null;
        }

        return $date;
    }

    public function check(string $sku, string $locationCode, string $rawTime): StockCheckResult
    {
        $result = new StockCheckResult;

        $time = $this->parseWib($rawTime);
        if ($time === null) {
            $result->status = 'invalid_time';

            return $result;
        }
        $result->at = $time;

        $item = DB::table('items')->where('sku', $sku)->first();
        if ($item === null) {
            $result->status = 'sku_not_found';
            $result->availableSkus = $this->stringList(DB::table('items')->orderBy('sku')->pluck('sku')->all());

            return $result;
        }
        $result->item = $item;

        $location = DB::table('locations')->where('code', $locationCode)->first();
        if ($location === null) {
            $result->status = 'location_not_found';
            $result->availableLocations = $this->stringList(DB::table('locations')->orderBy('code')->pluck('code')->all());

            return $result;
        }
        $result->location = $location;

        $result->nullTimeCount = DB::table('stock_movements')
            ->where('item_id', $item->id)
            ->where('location_id', $location->id)
            ->where('affects_stock', true)
            ->whereNull('event_at')
            ->count();

        $opening = DB::table('stock_movements')
            ->where('item_id', $item->id)
            ->where('location_id', $location->id)
            ->where('movement_type', 'stock_awal')
            ->where('event_at', '<=', $time)
            ->orderBy('event_at')
            ->first();

        $openingAt = DB::table('stock_movements')
            ->where('item_id', $item->id)
            ->where('location_id', $location->id)
            ->where('movement_type', 'stock_awal')
            ->min('event_at');
        $result->firstOpening = $openingAt === null ? null : (string) $openingAt;

        $result->counts = $this->counts((int) $item->id, (int) $location->id);

        if ($opening === null) {
            $result->status = 'no_opening';
            $result->comparisons = $this->comparisons($result->counts, $time, null, $result->firstOpening);

            return $result;
        }

        $result->ledger = DB::table('stock_movements')
            ->where('item_id', $item->id)
            ->where('location_id', $location->id)
            ->where('affects_stock', true)
            ->where('status', 'active')
            ->where('event_at', '<=', $time)
            ->orderBy('event_at')
            ->orderBy('id')
            ->get();

        $result->available = (int) $result->ledger->sum('quantity');

        $result->excluded = DB::table('stock_movements')
            ->where('item_id', $item->id)
            ->where('location_id', $location->id)
            ->where('affects_stock', true)
            ->where('status', '!=', 'active')
            ->count();

        $result->snapshots = DB::table('stock_movements')
            ->where('item_id', $item->id)
            ->where('location_id', $location->id)
            ->where('movement_type', 'saldo_bin')
            ->count();

        $result->comparisons = $this->comparisons($result->counts, $time, $result->available, $result->firstOpening);

        return $result;
    }

    /**
     * @return Collection<int, \stdClass>
     */
    private function counts(int $itemId, int $locationId): Collection
    {
        return DB::table('physical_stock_counts')
            ->leftJoin('bins', 'bins.id', '=', 'physical_stock_counts.bin_id')
            ->select('physical_stock_counts.*', 'bins.code as bin_code')
            ->where('physical_stock_counts.item_id', $itemId)
            ->where('physical_stock_counts.location_id', $locationId)
            ->orderBy('physical_stock_counts.counted_at')
            ->get();
    }

    /**
     * @param  Collection<int, \stdClass>  $counts
     * @return array<int, array{count: \stdClass, comparable: bool, reasons: array<int, string>, program_qty: int|null, diff: int|null, moves: int}>
     */
    private function comparisons(Collection $counts, Carbon $requestedAt, ?int $programQtyAtRequested, ?string $openingAt): array
    {
        $comparisons = [];

        foreach ($counts as $count) {
            $reasons = [];

            if ($count->bin_code !== null) {
                $reasons[] = "cakupan berbeda: hitung fisik hanya untuk satu BIN ({$count->bin_code}), sedangkan angka program mencakup seluruh lokasi (tidak ada rincian mutasi per BIN)";
            }
            if ($count->counted_at === null) {
                $reasons[] = 'waktu hitung fisik tidak tercatat';
            } else {
                if ($count->counted_at > $requestedAt->format('Y-m-d H:i:s')) {
                    $reasons[] = "waktu hitung fisik ({$count->counted_at}) melewati waktu cek ({$requestedAt->format('Y-m-d H:i:s')})";
                }
                if ($openingAt === null) {
                    $reasons[] = 'stok awal tidak tercatat';
                } elseif ($count->counted_at < $openingAt) {
                    $reasons[] = "waktu hitung fisik ({$count->counted_at}) lebih awal dari stok awal tercatat ({$openingAt}); program tidak punya data sebelum itu";
                }
            }

            if ($reasons !== []) {
                $comparisons[] = [
                    'count' => $count,
                    'comparable' => false,
                    'reasons' => $reasons,
                    'program_qty' => null,
                    'diff' => null,
                    'moves' => 0,
                ];

                continue;
            }

            $programAtCount = (int) DB::table('stock_movements')
                ->where('item_id', $count->item_id)
                ->where('location_id', $count->location_id)
                ->where('affects_stock', true)
                ->where('status', 'active')
                ->where('event_at', '<=', $count->counted_at)
                ->sum('quantity');

            $movesBetween = DB::table('stock_movements')
                ->where('item_id', $count->item_id)
                ->where('location_id', $count->location_id)
                ->where('affects_stock', true)
                ->where('status', 'active')
                ->where('event_at', '>', $count->counted_at)
                ->where('event_at', '<=', $requestedAt->format('Y-m-d H:i:s'))
                ->count();

            $comparisons[] = [
                'count' => $count,
                'comparable' => true,
                'reasons' => [],
                'program_qty' => $programAtCount,
                'diff' => (int) $count->counted_qty - $programAtCount,
                'moves' => $movesBetween,
            ];
        }

        return $comparisons;
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    private function stringList(array $values): array
    {
        return array_values(array_map(fn ($value): string => (string) $value, $values));
    }
}
