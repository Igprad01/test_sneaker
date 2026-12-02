<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = [
        'locations', 'bins', 'items', 'item_locations', 'orders', 'order_items',
        'order_events', 'pos_transactions', 'pos_transaction_items', 'stock_movements',
        'physical_stock_counts',
    ];

    public function test_import_dua_kali_tidak_menambah_baris_dan_menyimpan_sumber(): void
    {
        $hashes = [];
        foreach (glob(base_path('data/*.xlsx')) as $file) {
            $hashes[$file] = md5_file($file);
        }

        $this->artisan('toko:import')->assertExitCode(0);

        $first = $this->counts();
        $this->assertGreaterThan(0, $first['stock_movements']);
        $this->assertSame(57, $first['orders']);
        $this->assertSame(58, $first['order_items']);
        $this->assertSame(120, $first['pos_transaction_items']);
        $this->assertSame(10, $first['physical_stock_counts']);

        foreach (self::TABLES as $table) {
            $this->assertSame(0, DB::table($table)->whereNull('source_file')->count(), "{$table}.source_file kosong");
            $this->assertSame(0, DB::table($table)->whereNull('source_sheet')->count(), "{$table}.source_sheet kosong");
            $this->assertSame(0, DB::table($table)->where('source_row', '<', 2)->count(), "{$table}.source_row tidak valid");
        }

        $this->artisan('toko:import')->assertExitCode(0);

        $this->assertSame($first, $this->counts(), 'Impor kedua mengubah jumlah baris.');

        foreach ($hashes as $file => $hash) {
            $this->assertSame($hash, md5_file($file), 'File Excel berubah: '.basename($file));
        }
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        $counts = [];
        foreach (self::TABLES as $table) {
            $counts[$table] = DB::table($table)->count();
        }

        return $counts;
    }
}
