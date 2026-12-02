<?php

namespace Tests\Feature;

use App\Services\TokoLangkahImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TokoUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function importData(): void
    {
        $this->app->make(TokoLangkahImporter::class)->import(base_path('data'));
    }

    public function test_index_shows_summary_and_forms(): void
    {
        $this->importData();

        $this->get(route('toko.index'))
            ->assertOk()
            ->assertSee('Toko Langkah')
            ->assertSee('Impor Data Excel')
            ->assertSee('Cek Stok')
            ->assertSee('Cek Pesanan')
            ->assertSee('1.496');
    }

    public function test_stock_page_returns_units_and_evidence(): void
    {
        $this->importData();

        $this->get(route('toko.stok', [
            'sku' => 'SKU-0045',
            'lokasi' => 'CABANG-PUSAT',
            'waktu' => '2026-11-01 12:00:00',
        ]))
            ->assertOk()
            ->assertSee('34 unit')
            ->assertSee('ACT-0019')
            ->assertSee('Rincian ledger');
    }

    public function test_stock_page_rejects_invalid_time(): void
    {
        $this->get(route('toko.stok', [
            'sku' => 'SKU-0045',
            'lokasi' => 'CABANG-PUSAT',
            'waktu' => '2026-11-01',
        ]))
            ->assertOk()
            ->assertSee('Format waktu tidak valid');
    }

    public function test_order_page_shows_two_decisions(): void
    {
        $this->importData();

        $this->get(route('toko.pesanan', ['nomor' => 'ORD-0057']))
            ->assertOk()
            ->assertSee('KEPUTUSAN 1')
            ->assertSee('KEPUTUSAN 2')
            ->assertSee('BELUM BISA DIPASTIKAN')
            ->assertSee('tanggal_bayar kosong');
    }

    public function test_import_endpoint_inserts_and_reports(): void
    {
        $this->post(route('toko.import'))
            ->assertRedirect(route('toko.index'))
            ->assertSessionHas('import');

        $this->assertDatabaseCount('orders', 57);
        $this->assertDatabaseCount('stock_movements', 1496);
    }
}
