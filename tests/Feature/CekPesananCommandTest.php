<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CekPesananCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('toko:import')->assertExitCode(0);
    }

    public function test_pesanan_ambil_sendiri_tanpa_bukti_bayar_belum_bisa_dipastikan(): void
    {
        $this->artisan('toko:cek-pesanan', ['nomor_pesanan' => 'ORD-0057'])
            ->expectsOutputToContain('KEPUTUSAN 1')
            ->expectsOutputToContain('KEPUTUSAN 2')
            ->expectsOutputToContain('BELUM BISA DIPASTIKAN')
            ->expectsOutputToContain('tanggal_bayar kosong')
            ->expectsOutputToContain('02-online.xlsx')
            ->expectsOutputToContain('Proses Online')
            ->assertExitCode(0);
    }

    public function test_pesanan_dibatalkan_tetapi_tercatat_dikemas_tidak_boleh(): void
    {
        $this->artisan('toko:cek-pesanan', ['nomor_pesanan' => 'ORD-0006'])
            ->expectsOutputToContain('CANCELLED')
            ->expectsOutputToContain('TIDAK BOLEH')
            ->expectsOutputToContain('RET-0001')
            ->expectsOutputToContain('waktu_kemas=2026-11-01 11:08:56')
            ->expectsOutputToContain('Pembatalan / Retur')
            ->assertExitCode(0);
    }

    public function test_pesanan_sudah_delivered_tidak_boleh_diserahkan_lagi(): void
    {
        $this->artisan('toko:cek-pesanan', ['nomor_pesanan' => 'ORD-0005'])
            ->expectsOutputToContain('Penyerahan Barang')
            ->expectsOutputToContain('TIDAK BOLEH')
            ->expectsOutputToContain('penyerahan ganda')
            ->assertExitCode(0);
    }

    public function test_nomor_pesanan_tidak_dikenal_ditolak(): void
    {
        $this->artisan('toko:cek-pesanan', ['nomor_pesanan' => 'ORD-9999'])
            ->expectsOutputToContain('tidak ditemukan')
            ->assertExitCode(1);
    }
}
