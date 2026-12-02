<?php

namespace App\Services;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

class TokoLangkahImporter
{
    public const FILES = [
        '00-referensi.xlsx',
        '01-gudang.xlsx',
        '02-online.xlsx',
        '03-kasir.xlsx',
    ];

    public int $inserted = 0;

    public int $skipped = 0;

    /** @var list<string> */
    public array $warnings = [];

    /** @var array<string, int> */
    private array $locationIds = [];

    /** @var array<string, int> */
    private array $itemIds = [];

    /** @var array<string, int> */
    private array $binIds = [];

    /** @var array<string, int> */
    private array $orderIds = [];

    /** @var array<string, int> */
    private array $orderItemIds = [];

    /** @var array<string, int> */
    private array $posIds = [];

    /** @var list<array{file: string, sheet: string, rows: int}> */
    public array $processed = [];

    public function import(string $dir): int
    {
        $runId = DB::table('import_runs')->insertGetId([
            'started_at' => now()->format('Y-m-d H:i:s'),
            'source_dir' => $dir,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $paths = [];
        foreach (self::FILES as $name) {
            $path = rtrim($dir, '/\\').DIRECTORY_SEPARATOR.$name;
            if (! is_file($path)) {
                throw new RuntimeException("File wajib tidak ditemukan: {$path}");
            }
            $paths[$name] = $path;
        }

        DB::transaction(function () use ($paths) {
            $ref = $this->read($paths['00-referensi.xlsx']);
            $gudang = $this->read($paths['01-gudang.xlsx']);
            $online = $this->read($paths['02-online.xlsx']);
            $kasir = $this->read($paths['03-kasir.xlsx']);

            $this->importLocations($ref['Lokasi']);
            $this->importItems($ref['Produk']);
            $this->importOpeningStock($ref['Stok Awal']);
            $this->importBinSnapshot($gudang['Saldo BIN']);
            $this->importOrders($online['Pesanan Online']);
            $this->importOrderItems($online['Item Online']);
            $this->importOnlineEvents($online['Proses Online']);
            $this->importReturns($online['Retur Online']);
            $this->importPos($kasir['Penjualan Kasir']);
            $this->importPosItems($kasir['Item Kasir']);
            $this->importActivities($gudang['Aktivitas']);
            $this->importPhysicalCounts($gudang['Hitung Fisik']);
        });

        DB::table('import_runs')->where('id', $runId)->update([
            'finished_at' => now()->format('Y-m-d H:i:s'),
            'files' => json_encode($this->processed),
            'rows_inserted' => $this->inserted,
            'rows_skipped' => $this->skipped,
            'notes' => $this->warnings === [] ? null : implode("\n", $this->warnings),
            'updated_at' => now(),
        ]);

        return $runId;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function read(string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);

        $result = [];
        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            $data = $sheet->toArray(null, true, false, false);
            if ($data === []) {
                $result[$sheet->getTitle()] = [];

                continue;
            }

            $header = array_map(
                fn ($h) => mb_strtolower(trim((string) $h)),
                array_shift($data)
            );

            $rows = [];
            foreach ($data as $index => $row) {
                $assoc = ['__row' => $index + 2];
                $hasValue = false;
                foreach ($header as $col => $name) {
                    if ($name === '') {
                        continue;
                    }
                    $value = $row[$col] ?? null;
                    if ($value !== null && $value !== '') {
                        $hasValue = true;
                    }
                    $assoc[$name] = $value;
                }
                if ($hasValue) {
                    $rows[] = $assoc;
                }
            }
            $result[$sheet->getTitle()] = $rows;
            $this->processed[] = ['file' => basename($path), 'sheet' => $sheet->getTitle(), 'rows' => count($rows)];
        }

        $spreadsheet->disconnectWorksheets();

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importLocations(array $rows): void
    {
        foreach ($rows as $r) {
            $code = $this->text($r['kode_lokasi'] ?? null);
            $name = $this->text($r['nama_lokasi'] ?? null);
            if ($code === null || $name === null) {
                $this->warn('00-referensi.xlsx', 'Lokasi', $r['__row'], 'kode/nama lokasi kosong');

                continue;
            }
            $key = "lokasi:{$code}";
            $this->put('locations', [
                'code' => $code,
                'name' => $name,
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('00-referensi.xlsx', 'Lokasi', $key, $r['__row']),
                'source_file' => '00-referensi.xlsx',
                'source_sheet' => 'Lokasi',
                'source_row' => $r['__row'],
            ], '00-referensi.xlsx', 'Lokasi', $r['__row']);
            $this->locationIds[$code] ??= (int) DB::table('locations')->where('natural_key', $key)->value('id');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importItems(array $rows): void
    {
        foreach ($rows as $r) {
            $sku = $this->text($r['sku'] ?? null);
            if ($sku === null) {
                $this->warn('00-referensi.xlsx', 'Produk', $r['__row'], 'SKU kosong');

                continue;
            }
            $key = "produk:{$sku}";
            $this->put('items', [
                'sku' => $sku,
                'jenis' => $this->text($r['jenis'] ?? null) ?? '-',
                'ukuran' => $this->text($r['ukuran'] ?? null) ?? '-',
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('00-referensi.xlsx', 'Produk', $key, $r['__row']),
                'source_file' => '00-referensi.xlsx',
                'source_sheet' => 'Produk',
                'source_row' => $r['__row'],
            ], '00-referensi.xlsx', 'Produk', $r['__row']);
            $this->itemIds[$sku] ??= (int) DB::table('items')->where('natural_key', $key)->value('id');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importOpeningStock(array $rows): void
    {
        foreach ($rows as $r) {
            $sku = $this->text($r['sku'] ?? null);
            $location = $this->text($r['lokasi'] ?? null);
            $itemId = $sku !== null ? ($this->itemIds[$sku] ?? null) : null;
            $locationId = $location !== null ? ($this->locationIds[$location] ?? null) : null;
            if ($itemId === null || $locationId === null) {
                $this->warn('00-referensi.xlsx', 'Stok Awal', $r['__row'], "SKU/lokasi tidak dikenal ({$sku}/{$location})");

                continue;
            }
            $key = "stok-awal:{$sku}:{$location}";
            $this->put('stock_movements', [
                'item_id' => $itemId,
                'location_id' => $locationId,
                'bin_id' => null,
                'movement_type' => 'stock_awal',
                'source_ref' => $key,
                'quantity' => $this->integer($r['jumlah'] ?? null),
                'status' => 'active',
                'affects_stock' => true,
                'event_at' => $this->dateTime($r['waktu'] ?? null),
                'recorded_at' => $this->dateTime($r['waktu'] ?? null),
                'notes' => $this->text($r['keterangan'] ?? null),
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('00-referensi.xlsx', 'Stok Awal', $key, $r['__row']),
                'source_file' => '00-referensi.xlsx',
                'source_sheet' => 'Stok Awal',
                'source_row' => $r['__row'],
            ], '00-referensi.xlsx', 'Stok Awal', $r['__row']);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importBinSnapshot(array $rows): void
    {
        foreach ($rows as $r) {
            $sku = $this->text($r['sku'] ?? null);
            $location = $this->text($r['lokasi'] ?? null);
            $bin = $this->text($r['bin'] ?? null);
            $idSaldo = $this->text($r['id_saldo'] ?? null);
            $itemId = $sku !== null ? ($this->itemIds[$sku] ?? null) : null;
            $locationId = $location !== null ? ($this->locationIds[$location] ?? null) : null;
            if ($itemId === null || $locationId === null || $bin === null || $idSaldo === null) {
                $this->warn('01-gudang.xlsx', 'Saldo BIN', $r['__row'], "data tidak lengkap ({$idSaldo})");

                continue;
            }

            $binId = $this->ensureBin($location, $locationId, $bin, $r['__row']);

            $itemLocKey = "itemloc:{$sku}:{$location}:{$bin}";
            $this->put('item_locations', [
                'item_id' => $itemId,
                'location_id' => $locationId,
                'bin_id' => $binId,
                'natural_key' => $itemLocKey,
                'row_fingerprint' => $this->fingerprint('01-gudang.xlsx', 'Saldo BIN', $itemLocKey, $r['__row']),
                'source_file' => '01-gudang.xlsx',
                'source_sheet' => 'Saldo BIN',
                'source_row' => $r['__row'],
            ], '01-gudang.xlsx', 'Saldo BIN', $r['__row']);

            $key = "saldo-bin:{$idSaldo}";
            $this->put('stock_movements', [
                'item_id' => $itemId,
                'location_id' => $locationId,
                'bin_id' => $binId,
                'movement_type' => 'saldo_bin',
                'source_ref' => $idSaldo,
                'quantity' => $this->integer($r['jumlah_saat_ekspor'] ?? null),
                'status' => 'snapshot',
                'affects_stock' => false,
                'event_at' => $this->dateTime($r['waktu_ekspor'] ?? null),
                'recorded_at' => $this->dateTime($r['waktu_ekspor'] ?? null),
                'notes' => 'Snapshot ekspor BIN; tidak dijumlahkan sebagai mutasi.',
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('01-gudang.xlsx', 'Saldo BIN', $key, $r['__row']),
                'source_file' => '01-gudang.xlsx',
                'source_sheet' => 'Saldo BIN',
                'source_row' => $r['__row'],
            ], '01-gudang.xlsx', 'Saldo BIN', $r['__row']);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importOrders(array $rows): void
    {
        foreach ($rows as $r) {
            $orderNo = $this->text($r['nomor_pesanan'] ?? null);
            if ($orderNo === null) {
                $this->warn('02-online.xlsx', 'Pesanan Online', $r['__row'], 'nomor pesanan kosong');

                continue;
            }
            $location = $this->text($r['lokasi'] ?? null);
            $locationId = $location !== null ? ($this->locationIds[$location] ?? null) : null;
            if ($location !== null && $locationId === null) {
                $this->warn('02-online.xlsx', 'Pesanan Online', $r['__row'], "lokasi tidak dikenal ({$location})");
            }

            $key = "pesanan:{$orderNo}";
            $this->put('orders', [
                'order_no' => $orderNo,
                'pickup_location_id' => $locationId,
                'status_pesanan' => $this->text($r['status_pesanan'] ?? null) ?? 'TIDAK_DIKENAL',
                'status_internal' => $this->text($r['status_internal'] ?? null) ?? 'TIDAK_DIKENAL',
                'ordered_at' => $this->dateTime($r['waktu_pesan'] ?? null) ?? '1970-01-01 00:00:00',
                'paid_on' => $this->dateOnly($r['tanggal_bayar'] ?? null),
                'recorded_at' => $this->dateTime($r['waktu_catat'] ?? null),
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('02-online.xlsx', 'Pesanan Online', $key, $r['__row']),
                'source_file' => '02-online.xlsx',
                'source_sheet' => 'Pesanan Online',
                'source_row' => $r['__row'],
            ], '02-online.xlsx', 'Pesanan Online', $r['__row']);
            $this->orderIds[$orderNo] ??= (int) DB::table('orders')->where('natural_key', $key)->value('id');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importOrderItems(array $rows): void
    {
        foreach ($rows as $r) {
            $ref = $this->text($r['id_item'] ?? null);
            $orderNo = $this->text($r['nomor_pesanan'] ?? null);
            $sku = $this->text($r['sku'] ?? null);
            $orderId = $orderNo !== null ? ($this->orderIds[$orderNo] ?? null) : null;
            $itemId = $sku !== null ? ($this->itemIds[$sku] ?? null) : null;
            if ($ref === null || $orderId === null || $itemId === null) {
                $this->warn('02-online.xlsx', 'Item Online', $r['__row'], "data tidak lengkap ({$ref}/{$orderNo}/{$sku})");

                continue;
            }

            $key = "order-item:{$ref}";
            $this->put('order_items', [
                'order_id' => $orderId,
                'item_id' => $itemId,
                'external_ref' => $ref,
                'qty' => $this->integer($r['jumlah'] ?? null),
                'returned_qty' => $this->integer($r['jumlah_retur'] ?? null),
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('02-online.xlsx', 'Item Online', $key, $r['__row']),
                'source_file' => '02-online.xlsx',
                'source_sheet' => 'Item Online',
                'source_row' => $r['__row'],
            ], '02-online.xlsx', 'Item Online', $r['__row']);
            $this->orderItemIds[$ref] ??= (int) DB::table('order_items')->where('natural_key', $key)->value('id');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importOnlineEvents(array $rows): void
    {
        foreach ($rows as $r) {
            $ref = $this->text($r['id_proses'] ?? null);
            $itemRef = $this->text($r['id_item'] ?? null);
            $itemId = $itemRef !== null ? ($this->orderItemIds[$itemRef] ?? null) : null;
            if ($ref === null || $itemId === null) {
                $this->warn('02-online.xlsx', 'Proses Online', $r['__row'], "id_proses/item tidak dikenal ({$ref}/{$itemRef})");

                continue;
            }
            $orderId = (int) DB::table('order_items')->where('id', $itemId)->value('order_id');
            $locationId = DB::table('orders')->where('id', $orderId)->value('pickup_location_id');

            $key = "proses:{$ref}";
            $this->put('order_events', [
                'order_id' => $orderId,
                'order_item_id' => $itemId,
                'location_id' => $locationId,
                'event_type' => 'proses_online',
                'event_ref' => $ref,
                'status' => $this->text($r['status'] ?? null),
                'outcome' => null,
                'qty' => $this->integer($r['jumlah'] ?? null),
                'event_at' => $this->dateTime($r['waktu_catat'] ?? null),
                'changed_at' => $this->dateTime($r['waktu_ubah'] ?? null),
                'packed_at' => $this->dateTime($r['waktu_kemas'] ?? null),
                'stock_effect_at' => $this->dateTime($r['waktu_efek_stok'] ?? null),
                'finished_at' => null,
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('02-online.xlsx', 'Proses Online', $key, $r['__row']),
                'source_file' => '02-online.xlsx',
                'source_sheet' => 'Proses Online',
                'source_row' => $r['__row'],
            ], '02-online.xlsx', 'Proses Online', $r['__row']);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importReturns(array $rows): void
    {
        foreach ($rows as $r) {
            $ref = $this->text($r['id_retur'] ?? null);
            $orderNo = $this->text($r['nomor_pesanan'] ?? null);
            $orderId = $orderNo !== null ? ($this->orderIds[$orderNo] ?? null) : null;
            if ($ref === null || $orderId === null) {
                $this->warn('02-online.xlsx', 'Retur Online', $r['__row'], "data retur tidak lengkap ({$ref}/{$orderNo})");

                continue;
            }

            $key = "retur:{$ref}";
            $this->put('order_events', [
                'order_id' => $orderId,
                'order_item_id' => null,
                'location_id' => DB::table('orders')->where('id', $orderId)->value('pickup_location_id'),
                'event_type' => 'retur_online',
                'event_ref' => $ref,
                'status' => $this->text($r['status'] ?? null),
                'outcome' => $this->text($r['hasil_proses'] ?? null),
                'category' => $this->text($r['jenis'] ?? null),
                'qty' => null,
                'event_at' => $this->dateTime($r['waktu_catat'] ?? null),
                'changed_at' => null,
                'packed_at' => null,
                'stock_effect_at' => null,
                'finished_at' => $this->dateTime($r['waktu_selesai'] ?? null),
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('02-online.xlsx', 'Retur Online', $key, $r['__row']),
                'source_file' => '02-online.xlsx',
                'source_sheet' => 'Retur Online',
                'source_row' => $r['__row'],
            ], '02-online.xlsx', 'Retur Online', $r['__row']);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importPos(array $rows): void
    {
        foreach ($rows as $r) {
            $receiptNo = $this->text($r['nomor_struk'] ?? null);
            if ($receiptNo === null) {
                $this->warn('03-kasir.xlsx', 'Penjualan Kasir', $r['__row'], 'nomor struk kosong');

                continue;
            }
            $location = $this->text($r['lokasi'] ?? null);
            $locationId = $location !== null ? ($this->locationIds[$location] ?? null) : null;
            if ($locationId === null) {
                $this->warn('03-kasir.xlsx', 'Penjualan Kasir', $r['__row'], "lokasi tidak dikenal ({$location})");

                continue;
            }

            $key = "struk:{$receiptNo}";
            $this->put('pos_transactions', [
                'receipt_no' => $receiptNo,
                'location_id' => $locationId,
                'order_id' => null,
                'status' => $this->text($r['status'] ?? null) ?? 'TIDAK_DIKENAL',
                'return_flag' => (string) ($this->text($r['flag_retur'] ?? null) ?? '0'),
                'recorded_at' => $this->dateTime($r['waktu_catat'] ?? null),
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('03-kasir.xlsx', 'Penjualan Kasir', $key, $r['__row']),
                'source_file' => '03-kasir.xlsx',
                'source_sheet' => 'Penjualan Kasir',
                'source_row' => $r['__row'],
            ], '03-kasir.xlsx', 'Penjualan Kasir', $r['__row']);
            $this->posIds[$receiptNo] ??= (int) DB::table('pos_transactions')->where('natural_key', $key)->value('id');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importPosItems(array $rows): void
    {
        foreach ($rows as $r) {
            $ref = $this->text($r['id_item'] ?? null);
            $receiptNo = $this->text($r['nomor_struk'] ?? null);
            $sku = $this->text($r['sku'] ?? null);
            $posId = $receiptNo !== null ? ($this->posIds[$receiptNo] ?? null) : null;
            $itemId = $sku !== null ? ($this->itemIds[$sku] ?? null) : null;
            if ($ref === null || $posId === null || $itemId === null) {
                $this->warn('03-kasir.xlsx', 'Item Kasir', $r['__row'], "data tidak lengkap ({$ref}/{$receiptNo}/{$sku})");

                continue;
            }

            $locationId = (int) DB::table('pos_transactions')->where('id', $posId)->value('location_id');
            $binCode = $this->text($r['bin'] ?? null);
            $binId = null;
            if ($binCode !== null) {
                $binNatural = 'bin:'.DB::table('locations')->where('id', $locationId)->value('code').":{$binCode}";
                $binId = DB::table('bins')->where('natural_key', $binNatural)->value('id');
                if ($binId === null) {
                    $this->warn('03-kasir.xlsx', 'Item Kasir', $r['__row'], "BIN tidak ditemukan pada lokasi struk ({$binCode})");
                }
            }

            $key = "struk-item:{$ref}";
            $this->put('pos_transaction_items', [
                'pos_transaction_id' => $posId,
                'item_id' => $itemId,
                'bin_id' => $binId,
                'external_ref' => $ref,
                'qty' => $this->integer($r['jumlah'] ?? null),
                'recorded_at' => $this->dateTime($r['waktu_catat'] ?? null),
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('03-kasir.xlsx', 'Item Kasir', $key, $r['__row']),
                'source_file' => '03-kasir.xlsx',
                'source_sheet' => 'Item Kasir',
                'source_row' => $r['__row'],
            ], '03-kasir.xlsx', 'Item Kasir', $r['__row']);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importActivities(array $rows): void
    {
        foreach ($rows as $r) {
            $ref = $this->text($r['id_aktivitas'] ?? null);
            $sku = $this->text($r['sku'] ?? null);
            $location = $this->text($r['lokasi'] ?? null);
            $itemId = $sku !== null ? ($this->itemIds[$sku] ?? null) : null;
            $locationId = $location !== null ? ($this->locationIds[$location] ?? null) : null;
            if ($ref === null || $itemId === null || $locationId === null) {
                $this->warn('01-gudang.xlsx', 'Aktivitas', $r['__row'], "data tidak lengkap ({$ref}/{$sku}/{$location})");

                continue;
            }

            $asal = $this->text($r['id_asal'] ?? null);
            $orderId = null;
            $orderItemId = null;
            if ($asal !== null && str_starts_with($asal, 'FUL-')) {
                $event = DB::table('order_events')->where('event_ref', $asal)->first();
                if ($event !== null) {
                    $orderId = $event->order_id;
                    $orderItemId = $event->order_item_id;
                }
            }

            $key = "aktivitas:{$ref}";
            $this->put('stock_movements', [
                'item_id' => $itemId,
                'location_id' => $locationId,
                'bin_id' => null,
                'order_id' => $orderId,
                'order_item_id' => $orderItemId,
                'pos_transaction_id' => null,
                'movement_type' => $this->text($r['jenis'] ?? null) ?? 'tidak_dikenal',
                'source_ref' => $ref,
                'quantity' => $this->integer($r['jumlah'] ?? null),
                'status' => $this->text($r['status'] ?? null) ?? 'tidak_dikenal',
                'affects_stock' => $this->integer($r['mengubah_stok'] ?? null) === 1,
                'event_at' => $this->dateTime($r['waktu_kejadian'] ?? null),
                'recorded_at' => $this->dateTime($r['waktu_masuk_laporan'] ?? null),
                'notes' => implode('; ', [
                    'asal_data='.($this->text($r['asal_data'] ?? null) ?? '-'),
                    'id_asal='.($asal ?? '-'),
                    'id_detail_asal='.($this->text($r['id_detail_asal'] ?? null) ?? '-'),
                ]),
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('01-gudang.xlsx', 'Aktivitas', $key, $r['__row']),
                'source_file' => '01-gudang.xlsx',
                'source_sheet' => 'Aktivitas',
                'source_row' => $r['__row'],
            ], '01-gudang.xlsx', 'Aktivitas', $r['__row']);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importPhysicalCounts(array $rows): void
    {
        foreach ($rows as $r) {
            $ref = $this->text($r['id_baris'] ?? null);
            $sku = $this->text($r['sku'] ?? null);
            $location = $this->text($r['lokasi'] ?? null);
            $itemId = $sku !== null ? ($this->itemIds[$sku] ?? null) : null;
            $locationId = $location !== null ? ($this->locationIds[$location] ?? null) : null;
            if ($ref === null || $itemId === null || $locationId === null) {
                $this->warn('01-gudang.xlsx', 'Hitung Fisik', $r['__row'], "data tidak lengkap ({$ref}/{$sku}/{$location})");

                continue;
            }

            $binCode = $this->text($r['bin'] ?? null);
            $binId = null;
            if ($binCode !== null) {
                $binNatural = "bin:{$location}:{$binCode}";
                $binId = DB::table('bins')->where('natural_key', $binNatural)->value('id');
            }

            $key = "hitung:{$ref}";
            $this->put('physical_stock_counts', [
                'count_group_ref' => $this->text($r['id_hitung'] ?? null) ?? '-',
                'row_ref' => $ref,
                'item_id' => $itemId,
                'location_id' => $locationId,
                'bin_id' => $binId,
                'status' => $this->text($r['status_hitung'] ?? null) ?? 'tidak_dikenal',
                'started_at' => $this->dateTime($r['waktu_mulai'] ?? null),
                'counted_at' => $this->dateTime($r['waktu_baris'] ?? null),
                'system_qty_at_time' => $this->integer($r['jumlah_sistem_saat_itu'] ?? null),
                'counted_qty' => $this->integer($r['jumlah_dihitung'] ?? null),
                'recorded_diff' => $this->integer($r['selisih_dicatat'] ?? null),
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('01-gudang.xlsx', 'Hitung Fisik', $key, $r['__row']),
                'source_file' => '01-gudang.xlsx',
                'source_sheet' => 'Hitung Fisik',
                'source_row' => $r['__row'],
            ], '01-gudang.xlsx', 'Hitung Fisik', $r['__row']);
        }
    }

    private function ensureBin(string $locationCode, int $locationId, string $binCode, int $sourceRow): int
    {
        $key = "bin:{$locationCode}:{$binCode}";
        if (! isset($this->binIds[$key])) {
            $this->put('bins', [
                'location_id' => $locationId,
                'code' => $binCode,
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint('01-gudang.xlsx', 'Saldo BIN', $key, $sourceRow),
                'source_file' => '01-gudang.xlsx',
                'source_sheet' => 'Saldo BIN',
                'source_row' => $sourceRow,
            ], '01-gudang.xlsx', 'Saldo BIN', $sourceRow);
            $this->binIds[$key] = (int) DB::table('bins')->where('natural_key', $key)->value('id');
        }

        return $this->binIds[$key];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function put(string $table, array $row, string $file, string $sheet, int $sourceRow): void
    {
        $row['created_at'] = now();
        $row['updated_at'] = now();

        $inserted = DB::table($table)->insertOrIgnore($row);
        if ($inserted > 0) {
            $this->inserted++;
        } else {
            $this->skipped++;
        }
    }

    private function warn(string $file, string $sheet, int $row, string $message): void
    {
        $this->warnings[] = "{$file} / {$sheet} baris {$row}: {$message}";
    }

    private function fingerprint(string $file, string $sheet, string $naturalKey, int $sourceRow): string
    {
        return hash('sha256', implode('|', [$file, $sheet, $naturalKey, $sourceRow]));
    }

    private function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function integer(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        return (int) round((float) $value);
    }

    private function dateTime(mixed $value): ?string
    {
        $date = $this->parseDate($value);

        return $date?->format('Y-m-d H:i:s');
    }

    private function dateOnly(mixed $value): ?string
    {
        $date = $this->parseDate($value);

        return $date?->format('Y-m-d');
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value);
        }
        if (is_numeric($value) && (float) $value > 1000) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value));
        }

        $text = trim((string) $value);
        foreach (['Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y'] as $format) {
            try {
                $date = Carbon::createFromFormat($format, $text);
            } catch (\Throwable) {
                continue;
            }
            if ($date->format($format) === $text) {
                return $date;
            }
        }

        $this->warnings[] = "Nilai tanggal tidak dikenali: '{$text}'";

        return null;
    }
}
