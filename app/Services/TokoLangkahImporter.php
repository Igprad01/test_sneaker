<?php

namespace App\Services;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

class TokoLangkahImporter
{
    public const FILES = [
        'referensi' => '00-referensi.xlsx',
        'gudang' => '01-gudang.xlsx',
        'online' => '02-online.xlsx',
        'kasir' => '03-kasir.xlsx',
    ];

    /** @var array<string, list<string>> */
    private const REQUIRED_SHEETS = [
        'referensi' => ['Lokasi', 'Produk', 'Stok Awal'],
        'gudang' => ['Saldo BIN', 'Aktivitas', 'Hitung Fisik'],
        'online' => ['Pesanan Online', 'Item Online', 'Proses Online', 'Retur Online'],
        'kasir' => ['Penjualan Kasir', 'Item Kasir'],
    ];

    /** @var list<string> */
    private const METADATA_COLUMNS = [
        'natural_key',
        'row_fingerprint',
        'source_file',
        'source_sheet',
        'source_row',
    ];

    public int $inserted = 0;

    public int $updated = 0;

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

    public function import(string $dir, bool $replaceAll = false): int
    {
        $files = [];
        foreach (self::FILES as $type => $name) {
            $path = rtrim($dir, '/\\').DIRECTORY_SEPARATOR.$name;
            if (! is_file($path)) {
                throw new RuntimeException("File wajib tidak ditemukan: {$path}");
            }
            $files[$type] = [
                'path' => $path,
                'name' => $name,
            ];
        }

        return $this->importFiles($files, $dir, $replaceAll);
    }

    /**
     * @param  array<string, array{path: string, name?: string}>  $files
     */
    public function importFiles(array $files, string $sourceLabel = 'external', bool $replaceAll = false): int
    {
        $this->inserted = 0;
        $this->updated = 0;
        $this->skipped = 0;
        $this->warnings = [];
        $this->processed = [];

        if ($files === []) {
            throw new RuntimeException('Minimal satu file Excel eksternal harus disediakan.');
        }

        /** @var array<string, array<string, list<array<string, mixed>>>> $workbooks */
        $workbooks = [];
        /** @var array<string, string> $fileNames */
        $fileNames = [];

        foreach ($files as $type => $entry) {
            if (! isset(self::REQUIRED_SHEETS[$type])) {
                throw new RuntimeException("Jenis file tidak dikenali: {$type}");
            }

            $path = $entry['path'];
            if (! is_file($path)) {
                throw new RuntimeException("File tidak ditemukan: {$path}");
            }

            $fileName = $entry['name'] ?? basename($path);
            $sheets = $this->read($path, $fileName);

            foreach (self::REQUIRED_SHEETS[$type] as $requiredSheet) {
                if (! array_key_exists($requiredSheet, $sheets)) {
                    throw new RuntimeException("Sheet '{$requiredSheet}' tidak ditemukan di file {$type} ({$fileName}).");
                }
            }

            $workbooks[$type] = $sheets;
            $fileNames[$type] = $fileName;
        }

        $runId = DB::table('import_runs')->insertGetId([
            'started_at' => now()->format('Y-m-d H:i:s'),
            'source_dir' => $sourceLabel,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::transaction(function () use ($workbooks, $fileNames, $replaceAll): void {
            if ($replaceAll) {
                $this->clearBusinessTables();
            }

            $this->preloadExistingIds();

            if (isset($workbooks['referensi'])) {
                $refFile = $fileNames['referensi'];
                $this->importLocations($workbooks['referensi']['Lokasi'], $refFile);
                $this->importItems($workbooks['referensi']['Produk'], $refFile);
                $this->importOpeningStock($workbooks['referensi']['Stok Awal'], $refFile);
            }

            if (isset($workbooks['gudang'])) {
                $this->importBinSnapshot($workbooks['gudang']['Saldo BIN'], $fileNames['gudang']);
            }

            if (isset($workbooks['online'])) {
                $onlineFile = $fileNames['online'];
                $this->importOrders($workbooks['online']['Pesanan Online'], $onlineFile);
                $this->importOrderItems($workbooks['online']['Item Online'], $onlineFile);
                $this->importOnlineEvents($workbooks['online']['Proses Online'], $onlineFile);
                $this->importReturns($workbooks['online']['Retur Online'], $onlineFile);
            }

            if (isset($workbooks['kasir'])) {
                $kasirFile = $fileNames['kasir'];
                $this->importPos($workbooks['kasir']['Penjualan Kasir'], $kasirFile);
                $this->importPosItems($workbooks['kasir']['Item Kasir'], $kasirFile);
            }

            if (isset($workbooks['gudang'])) {
                $gudangFile = $fileNames['gudang'];
                $this->importActivities($workbooks['gudang']['Aktivitas'], $gudangFile);
                $this->importPhysicalCounts($workbooks['gudang']['Hitung Fisik'], $gudangFile);
            }
        });

        $runUpdate = [
            'finished_at' => now()->format('Y-m-d H:i:s'),
            'files' => json_encode($this->processed),
            'rows_inserted' => $this->inserted,
            'rows_skipped' => $this->skipped,
            'notes' => $this->warnings === [] ? null : implode("\n", $this->warnings),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('import_runs', 'rows_updated')) {
            $runUpdate['rows_updated'] = $this->updated;
        }

        DB::table('import_runs')->where('id', $runId)->update($runUpdate);

        return $runId;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function read(string $path, ?string $displayName = null): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);
        $label = $displayName ?? basename($path);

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
            $this->processed[] = ['file' => $label, 'sheet' => $sheet->getTitle(), 'rows' => count($rows)];
        }

        $spreadsheet->disconnectWorksheets();

        return $result;
    }

    private function clearBusinessTables(): void
    {
        foreach ([
            'physical_stock_counts',
            'stock_movements',
            'pos_transaction_items',
            'pos_transactions',
            'order_events',
            'order_items',
            'orders',
            'item_locations',
            'bins',
            'items',
            'locations',
        ] as $table) {
            DB::table($table)->delete();
        }
    }

    private function preloadExistingIds(): void
    {
        $this->locationIds = [];
        foreach (DB::table('locations')->get(['id', 'code']) as $row) {
            $this->locationIds[(string) $row->code] = (int) $row->id;
        }

        $this->itemIds = [];
        foreach (DB::table('items')->get(['id', 'sku']) as $row) {
            $this->itemIds[(string) $row->sku] = (int) $row->id;
        }

        $this->binIds = [];
        foreach (DB::table('bins')->get(['id', 'natural_key']) as $row) {
            $this->binIds[(string) $row->natural_key] = (int) $row->id;
        }

        $this->orderIds = [];
        foreach (DB::table('orders')->get(['id', 'order_no']) as $row) {
            $this->orderIds[(string) $row->order_no] = (int) $row->id;
        }

        $this->orderItemIds = [];
        foreach (DB::table('order_items')->get(['id', 'external_ref']) as $row) {
            $this->orderItemIds[(string) $row->external_ref] = (int) $row->id;
        }

        $this->posIds = [];
        foreach (DB::table('pos_transactions')->get(['id', 'receipt_no']) as $row) {
            $this->posIds[(string) $row->receipt_no] = (int) $row->id;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importLocations(array $rows, string $fileName): void
    {
        foreach ($rows as $r) {
            $code = $this->text($r['kode_lokasi'] ?? null);
            $name = $this->text($r['nama_lokasi'] ?? null);
            if ($code === null || $name === null) {
                $this->warn($fileName, 'Lokasi', $r['__row'], 'kode/nama lokasi kosong');

                continue;
            }
            $key = "lokasi:{$code}";
            $this->put('locations', [
                'code' => $code,
                'name' => $name,
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint($fileName, 'Lokasi', $key, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Lokasi',
                'source_row' => $r['__row'],
            ]);
            $this->locationIds[$code] ??= (int) DB::table('locations')->where('natural_key', $key)->value('id');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importItems(array $rows, string $fileName): void
    {
        foreach ($rows as $r) {
            $sku = $this->text($r['sku'] ?? null);
            if ($sku === null) {
                $this->warn($fileName, 'Produk', $r['__row'], 'SKU kosong');

                continue;
            }
            $key = "produk:{$sku}";
            $this->put('items', [
                'sku' => $sku,
                'jenis' => $this->text($r['jenis'] ?? null) ?? '-',
                'ukuran' => $this->text($r['ukuran'] ?? null) ?? '-',
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint($fileName, 'Produk', $key, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Produk',
                'source_row' => $r['__row'],
            ]);
            $this->itemIds[$sku] ??= (int) DB::table('items')->where('natural_key', $key)->value('id');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importOpeningStock(array $rows, string $fileName): void
    {
        foreach ($rows as $r) {
            $sku = $this->text($r['sku'] ?? null);
            $location = $this->text($r['lokasi'] ?? null);
            $itemId = $sku !== null ? ($this->itemIds[$sku] ?? null) : null;
            $locationId = $location !== null ? ($this->locationIds[$location] ?? null) : null;
            if ($itemId === null || $locationId === null) {
                $this->warn($fileName, 'Stok Awal', $r['__row'], "SKU/lokasi tidak dikenal ({$sku}/{$location})");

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
                'affects_stock' => 1,
                'event_at' => $this->dateTime($r['waktu'] ?? null),
                'recorded_at' => $this->dateTime($r['waktu'] ?? null),
                'notes' => $this->text($r['keterangan'] ?? null),
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint($fileName, 'Stok Awal', $key, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Stok Awal',
                'source_row' => $r['__row'],
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importBinSnapshot(array $rows, string $fileName): void
    {
        foreach ($rows as $r) {
            $sku = $this->text($r['sku'] ?? null);
            $location = $this->text($r['lokasi'] ?? null);
            $bin = $this->text($r['bin'] ?? null);
            $idSaldo = $this->text($r['id_saldo'] ?? null);
            $itemId = $sku !== null ? ($this->itemIds[$sku] ?? null) : null;
            $locationId = $location !== null ? ($this->locationIds[$location] ?? null) : null;
            if ($itemId === null || $locationId === null || $bin === null || $idSaldo === null) {
                $this->warn($fileName, 'Saldo BIN', $r['__row'], "data tidak lengkap ({$idSaldo})");

                continue;
            }

            $binId = $this->ensureBin($location, $locationId, $bin, $r['__row'], $fileName);

            $itemLocKey = "itemloc:{$sku}:{$location}:{$bin}";
            $this->put('item_locations', [
                'item_id' => $itemId,
                'location_id' => $locationId,
                'bin_id' => $binId,
                'natural_key' => $itemLocKey,
                'row_fingerprint' => $this->fingerprint($fileName, 'Saldo BIN', $itemLocKey, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Saldo BIN',
                'source_row' => $r['__row'],
            ]);

            $key = "saldo-bin:{$idSaldo}";
            $this->put('stock_movements', [
                'item_id' => $itemId,
                'location_id' => $locationId,
                'bin_id' => $binId,
                'movement_type' => 'saldo_bin',
                'source_ref' => $idSaldo,
                'quantity' => $this->integer($r['jumlah_saat_ekspor'] ?? null),
                'status' => 'snapshot',
                'affects_stock' => 0,
                'event_at' => $this->dateTime($r['waktu_ekspor'] ?? null),
                'recorded_at' => $this->dateTime($r['waktu_ekspor'] ?? null),
                'notes' => 'Snapshot ekspor BIN; tidak dijumlahkan sebagai mutasi.',
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint($fileName, 'Saldo BIN', $key, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Saldo BIN',
                'source_row' => $r['__row'],
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importOrders(array $rows, string $fileName): void
    {
        foreach ($rows as $r) {
            $orderNo = $this->text($r['nomor_pesanan'] ?? null);
            if ($orderNo === null) {
                $this->warn($fileName, 'Pesanan Online', $r['__row'], 'nomor pesanan kosong');

                continue;
            }
            $location = $this->text($r['lokasi'] ?? null);
            $locationId = $location !== null ? ($this->locationIds[$location] ?? null) : null;
            if ($location !== null && $locationId === null) {
                $this->warn($fileName, 'Pesanan Online', $r['__row'], "lokasi tidak dikenal ({$location})");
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
                'row_fingerprint' => $this->fingerprint($fileName, 'Pesanan Online', $key, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Pesanan Online',
                'source_row' => $r['__row'],
            ]);
            $this->orderIds[$orderNo] ??= (int) DB::table('orders')->where('natural_key', $key)->value('id');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importOrderItems(array $rows, string $fileName): void
    {
        foreach ($rows as $r) {
            $ref = $this->text($r['id_item'] ?? null);
            $orderNo = $this->text($r['nomor_pesanan'] ?? null);
            $sku = $this->text($r['sku'] ?? null);
            $orderId = $orderNo !== null ? ($this->orderIds[$orderNo] ?? null) : null;
            $itemId = $sku !== null ? ($this->itemIds[$sku] ?? null) : null;
            if ($ref === null || $orderId === null || $itemId === null) {
                $this->warn($fileName, 'Item Online', $r['__row'], "data tidak lengkap ({$ref}/{$orderNo}/{$sku})");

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
                'row_fingerprint' => $this->fingerprint($fileName, 'Item Online', $key, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Item Online',
                'source_row' => $r['__row'],
            ]);
            $this->orderItemIds[$ref] ??= (int) DB::table('order_items')->where('natural_key', $key)->value('id');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importOnlineEvents(array $rows, string $fileName): void
    {
        foreach ($rows as $r) {
            $ref = $this->text($r['id_proses'] ?? null);
            $itemRef = $this->text($r['id_item'] ?? null);
            $itemId = $itemRef !== null ? ($this->orderItemIds[$itemRef] ?? null) : null;
            if ($ref === null || $itemId === null) {
                $this->warn($fileName, 'Proses Online', $r['__row'], "id_proses/item tidak dikenal ({$ref}/{$itemRef})");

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
                'row_fingerprint' => $this->fingerprint($fileName, 'Proses Online', $key, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Proses Online',
                'source_row' => $r['__row'],
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importReturns(array $rows, string $fileName): void
    {
        foreach ($rows as $r) {
            $ref = $this->text($r['id_retur'] ?? null);
            $orderNo = $this->text($r['nomor_pesanan'] ?? null);
            $orderId = $orderNo !== null ? ($this->orderIds[$orderNo] ?? null) : null;
            if ($ref === null || $orderId === null) {
                $this->warn($fileName, 'Retur Online', $r['__row'], "data retur tidak lengkap ({$ref}/{$orderNo})");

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
                'row_fingerprint' => $this->fingerprint($fileName, 'Retur Online', $key, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Retur Online',
                'source_row' => $r['__row'],
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importPos(array $rows, string $fileName): void
    {
        foreach ($rows as $r) {
            $receiptNo = $this->text($r['nomor_struk'] ?? null);
            if ($receiptNo === null) {
                $this->warn($fileName, 'Penjualan Kasir', $r['__row'], 'nomor struk kosong');

                continue;
            }
            $location = $this->text($r['lokasi'] ?? null);
            $locationId = $location !== null ? ($this->locationIds[$location] ?? null) : null;
            if ($locationId === null) {
                $this->warn($fileName, 'Penjualan Kasir', $r['__row'], "lokasi tidak dikenal ({$location})");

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
                'row_fingerprint' => $this->fingerprint($fileName, 'Penjualan Kasir', $key, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Penjualan Kasir',
                'source_row' => $r['__row'],
            ]);
            $this->posIds[$receiptNo] ??= (int) DB::table('pos_transactions')->where('natural_key', $key)->value('id');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importPosItems(array $rows, string $fileName): void
    {
        foreach ($rows as $r) {
            $ref = $this->text($r['id_item'] ?? null);
            $receiptNo = $this->text($r['nomor_struk'] ?? null);
            $sku = $this->text($r['sku'] ?? null);
            $posId = $receiptNo !== null ? ($this->posIds[$receiptNo] ?? null) : null;
            $itemId = $sku !== null ? ($this->itemIds[$sku] ?? null) : null;
            if ($ref === null || $posId === null || $itemId === null) {
                $this->warn($fileName, 'Item Kasir', $r['__row'], "data tidak lengkap ({$ref}/{$receiptNo}/{$sku})");

                continue;
            }

            $locationId = (int) DB::table('pos_transactions')->where('id', $posId)->value('location_id');
            $binCode = $this->text($r['bin'] ?? null);
            $binId = null;
            if ($binCode !== null) {
                $binNatural = 'bin:'.DB::table('locations')->where('id', $locationId)->value('code').":{$binCode}";
                $binId = DB::table('bins')->where('natural_key', $binNatural)->value('id');
                if ($binId === null) {
                    $this->warn($fileName, 'Item Kasir', $r['__row'], "BIN tidak ditemukan pada lokasi struk ({$binCode})");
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
                'row_fingerprint' => $this->fingerprint($fileName, 'Item Kasir', $key, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Item Kasir',
                'source_row' => $r['__row'],
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importActivities(array $rows, string $fileName): void
    {
        foreach ($rows as $r) {
            $ref = $this->text($r['id_aktivitas'] ?? null);
            $sku = $this->text($r['sku'] ?? null);
            $location = $this->text($r['lokasi'] ?? null);
            $itemId = $sku !== null ? ($this->itemIds[$sku] ?? null) : null;
            $locationId = $location !== null ? ($this->locationIds[$location] ?? null) : null;
            if ($ref === null || $itemId === null || $locationId === null) {
                $this->warn($fileName, 'Aktivitas', $r['__row'], "data tidak lengkap ({$ref}/{$sku}/{$location})");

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
                'affects_stock' => $this->integer($r['mengubah_stok'] ?? null) === 1 ? 1 : 0,
                'event_at' => $this->dateTime($r['waktu_kejadian'] ?? null),
                'recorded_at' => $this->dateTime($r['waktu_masuk_laporan'] ?? null),
                'notes' => implode('; ', [
                    'asal_data='.($this->text($r['asal_data'] ?? null) ?? '-'),
                    'id_asal='.($asal ?? '-'),
                    'id_detail_asal='.($this->text($r['id_detail_asal'] ?? null) ?? '-'),
                ]),
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint($fileName, 'Aktivitas', $key, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Aktivitas',
                'source_row' => $r['__row'],
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function importPhysicalCounts(array $rows, string $fileName): void
    {
        foreach ($rows as $r) {
            $ref = $this->text($r['id_baris'] ?? null);
            $sku = $this->text($r['sku'] ?? null);
            $location = $this->text($r['lokasi'] ?? null);
            $itemId = $sku !== null ? ($this->itemIds[$sku] ?? null) : null;
            $locationId = $location !== null ? ($this->locationIds[$location] ?? null) : null;
            if ($ref === null || $itemId === null || $locationId === null) {
                $this->warn($fileName, 'Hitung Fisik', $r['__row'], "data tidak lengkap ({$ref}/{$sku}/{$location})");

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
                'row_fingerprint' => $this->fingerprint($fileName, 'Hitung Fisik', $key, $r['__row']),
                'source_file' => $fileName,
                'source_sheet' => 'Hitung Fisik',
                'source_row' => $r['__row'],
            ]);
        }
    }

    private function ensureBin(string $locationCode, int $locationId, string $binCode, int $sourceRow, string $fileName): int
    {
        $key = "bin:{$locationCode}:{$binCode}";
        if (! isset($this->binIds[$key])) {
            $this->put('bins', [
                'location_id' => $locationId,
                'code' => $binCode,
                'natural_key' => $key,
                'row_fingerprint' => $this->fingerprint($fileName, 'Saldo BIN', $key, $sourceRow),
                'source_file' => $fileName,
                'source_sheet' => 'Saldo BIN',
                'source_row' => $sourceRow,
            ]);
            $this->binIds[$key] = (int) DB::table('bins')->where('natural_key', $key)->value('id');
        }

        return $this->binIds[$key];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function put(string $table, array $row): void
    {
        $naturalKey = (string) ($row['natural_key'] ?? '');
        $existing = $naturalKey !== ''
            ? DB::table($table)->where('natural_key', $naturalKey)->first()
            : null;

        if ($existing === null) {
            $row['created_at'] = now();
            $row['updated_at'] = now();
            $inserted = DB::table($table)->insertOrIgnore($row);
            if ($inserted > 0) {
                $this->inserted++;
            } else {
                $this->skipped++;
            }

            return;
        }

        $dataChanged = false;
        $metaChanged = false;

        foreach ($row as $column => $value) {
            $current = $existing->{$column} ?? null;
            if ($this->valuesMatch($current, $value)) {
                continue;
            }

            if (in_array($column, self::METADATA_COLUMNS, true)) {
                $metaChanged = true;
            } else {
                $dataChanged = true;
            }
        }

        if ($dataChanged) {
            $update = $row;
            unset($update['natural_key']);
            $update['updated_at'] = now();
            DB::table($table)->where('id', $existing->id)->update($update);
            $this->updated++;

            return;
        }

        if ($metaChanged) {
            DB::table($table)->where('id', $existing->id)->update([
                'row_fingerprint' => $row['row_fingerprint'],
                'source_file' => $row['source_file'],
                'source_sheet' => $row['source_sheet'],
                'source_row' => $row['source_row'],
                'updated_at' => now(),
            ]);
        }

        $this->skipped++;
    }

    private function valuesMatch(mixed $current, mixed $incoming): bool
    {
        if ($current === null && $incoming === null) {
            return true;
        }

        if ($current === null || $incoming === null) {
            return false;
        }

        return (string) $current === (string) $incoming;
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
