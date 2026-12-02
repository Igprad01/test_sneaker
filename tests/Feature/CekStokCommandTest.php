<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CekStokCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('toko:import')->assertExitCode(0);
    }

    public function test_menghitung_stok_sampai_waktu_tertentu_dengan_bukti_baris(): void
    {
        $this->artisan('toko:cek-stok', [
            'sku' => 'SKU-0045',
            'lokasi' => 'CABANG-PUSAT',
            'waktu_wib' => '2026-11-01 12:00:00',
        ])
            ->expectsOutputToContain('HASIL: 34 unit')
            ->expectsOutputToContain('stock_awal')
            ->expectsOutputToContain('ACT-0019')
            ->expectsOutputToContain('00-referensi.xlsx')
            ->expectsOutputToContain('Stok Awal')
            ->assertExitCode(0);
    }

    public function test_hitung_fisik_tidak_dibandingkan_saat_cakupan_bin_dan_waktu_berbeda(): void
    {
        $this->artisan('toko:cek-stok', [
            'sku' => 'SKU-0017',
            'lokasi' => 'CABANG-PUSAT',
            'waktu_wib' => '2026-11-03 12:00:00',
        ])
            ->expectsOutputToContain('CL-0003')
            ->expectsOutputToContain('TIDAK DAPAT DIBANDINGKAN')
            ->expectsOutputToContain('BIN-0043')
            ->expectsOutputToContain('lebih awal dari stok awal')
            ->assertExitCode(0);
    }

    public function test_hitung_fisik_dibandingkan_saat_sku_cakupan_dan_waktu_valid(): void
    {
        $itemId = DB::table('items')->where('sku', 'SKU-0045')->value('id');
        $locationId = DB::table('locations')->where('code', 'CABANG-PUSAT')->value('id');

        DB::table('physical_stock_counts')->insert([
            'count_group_ref' => 'CNT-TEST',
            'row_ref' => 'CL-TEST',
            'item_id' => $itemId,
            'location_id' => $locationId,
            'bin_id' => null,
            'status' => 'closed',
            'started_at' => '2026-11-02 00:00:00',
            'counted_at' => '2026-11-02 00:00:00',
            'system_qty_at_time' => 34,
            'counted_qty' => 30,
            'recorded_diff' => -4,
            'natural_key' => 'hitung:CL-TEST',
            'row_fingerprint' => hash('sha256', 'CL-TEST'),
            'source_file' => 'uji.xlsx',
            'source_sheet' => 'Hitung Fisik',
            'source_row' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('toko:cek-stok', [
            'sku' => 'SKU-0045',
            'lokasi' => 'CABANG-PUSAT',
            'waktu_wib' => '2026-11-02 12:00:00',
        ])
            ->expectsOutputToContain('CL-TEST: DAPAT DIBANDINGKAN')
            ->expectsOutputToContain('= -4')
            ->assertExitCode(0);
    }

    public function test_waktu_tanpa_detik_ditolak(): void
    {
        $this->artisan('toko:cek-stok', [
            'sku' => 'SKU-0045',
            'lokasi' => 'CABANG-PUSAT',
            'waktu_wib' => '2026-11-01 12:00',
        ])
            ->expectsOutputToContain('Format waktu harus YYYY-MM-DD HH:MM:SS')
            ->assertExitCode(1);
    }

    public function test_sku_tanpa_stok_awal_menyebutkan_data_yang_kurang(): void
    {
        $this->artisan('toko:cek-stok', [
            'sku' => 'SKU-0001',
            'lokasi' => 'GUDANG-ONLINE',
            'waktu_wib' => '2026-11-03 12:00:00',
        ])
            ->expectsOutputToContain('ANGKA TIDAK DAPAT DIHITUNG')
            ->expectsOutputToContain('Data yang kurang')
            ->assertExitCode(0);
    }
}
