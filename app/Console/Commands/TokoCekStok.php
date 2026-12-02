<?php

namespace App\Console\Commands;

use App\Services\StockChecker;
use App\Services\StockCheckResult;
use Illuminate\Console\Command;

class TokoCekStok extends Command
{
    protected $signature = 'toko:cek-stok {sku} {lokasi} {waktu_wib}';

    protected $description = 'Hitung unit yang dapat dijual untuk SKU+lokasi sampai waktu WIB tertentu';

    public function handle(StockChecker $checker): int
    {
        $sku = trim((string) $this->argument('sku'));
        $locationCode = trim((string) $this->argument('lokasi'));
        $rawTime = trim((string) $this->argument('waktu_wib'));

        $result = $checker->check($sku, $locationCode, $rawTime);

        if ($result->status === 'invalid_time') {
            $this->error("Format waktu harus YYYY-MM-DD HH:MM:SS (WIB). Diterima: '{$rawTime}'");

            return self::FAILURE;
        }

        if ($result->status === 'sku_not_found') {
            $this->error("SKU '{$sku}' tidak ditemukan di tabel items.");
            $this->line('SKU tersedia ('.count($result->availableSkus).'): '.implode(', ', array_slice($result->availableSkus, 0, 15)).(count($result->availableSkus) > 15 ? ', ...' : ''));

            return self::FAILURE;
        }

        if ($result->status === 'location_not_found') {
            $this->error("Lokasi '{$locationCode}' tidak ditemukan di tabel locations.");
            $this->line('Lokasi tersedia: '.implode(', ', $result->availableLocations));

            return self::FAILURE;
        }

        $this->info('Cek Stok Toko Langkah');
        $this->line("SKU       : {$result->item->sku} ({$result->item->jenis}, ukuran {$result->item->ukuran})");
        $this->line("Lokasi    : {$result->location->code} ({$result->location->name})");
        $this->line("Waktu cek : {$result->at->format('Y-m-d H:i:s')} WIB");
        $this->newLine();

        if ($result->nullTimeCount > 0) {
            $this->warn("Ada {$result->nullTimeCount} mutasi yang mengubah stok tetapi tidak punya waktu kejadian; mutasi ini diabaikan.");
        }

        if ($result->status === 'no_opening') {
            $this->error('ANGKA TIDAK DAPAT DIHITUNG.');
            $this->line('Alasan: stok awal untuk SKU ini di lokasi ini tidak tercatat pada waktu yang diminta.');
            $this->line('Data yang kurang: baris 00-referensi.xlsx / sheet "Stok Awal" dengan kombinasi SKU+lokasi tersebut, atau stok awal yang lebih awal dari waktu cek.');
            $this->line('Stok awal paling awal yang ada untuk kombinasi ini: '.($result->firstOpening ?? 'tidak ada sama sekali'));
            $this->newLine();
            $this->renderPhysicalCounts($result);

            return self::SUCCESS;
        }

        $this->line('HASIL: '.$result->available.' unit dapat dijual menurut catatan sampai '.$result->at->format('Y-m-d H:i:s').' WIB.');
        if ($result->available < 0) {
            $this->warn('Hasil negatif: data mutasi menunjukkan lebih banyak barang keluar daripada yang tercatat masuk.');
        }
        $this->newLine();

        $this->line('Asumsi dan rumus:');
        $this->line('  jumlah = stok awal + SUM(quantity) dari stock_movements yang affects_stock=1,');
        $this->line('           status=active, dan event_at (waktu_kejadian) <= waktu cek.');
        $this->line('  - Stok Awal (00-referensi / Stok Awal) dipakai sebagai saldo pembuka per '.($result->firstOpening ?? '-').'.');
        $this->line('  - Hanya 01-gudang / Aktivitas dengan mengubah_stok=1 dan status=active yang dijumlahkan.');
        $this->line('  - Baris dengan mengubah_stok=0 (seperti "reserved") TIDAK mengurangi stok.');
        $this->line('  - Saldo BIN adalah snapshot bukti pada waktu_ekspor, bukan mutasi; '.$result->snapshots.' baris tidak dijumlahkan.');
        $this->line('  - Item Kasir/Item Online tidak dijumlahkan ulang karena efeknya sudah tercatat di Aktivitas.');
        if ($result->excluded > 0) {
            $this->line('  - '.$result->excluded.' baris berstatus selain active tidak dijumlahkan.');
        }
        $this->newLine();

        $this->info('Rincian ledger ('.$result->ledger->count().' baris, kronologis):');
        $this->table(
            ['Waktu (WIB)', 'Tipe', 'Delta', 'Ref', 'Status', 'File', 'Sheet', 'Baris'],
            $result->ledger->map(fn ($row) => [
                $row->event_at,
                $row->movement_type,
                ($row->quantity > 0 ? '+' : '').$row->quantity,
                $row->source_ref ?? '-',
                $row->status,
                $row->source_file,
                $row->source_sheet,
                $row->source_row,
            ])->all(),
        );

        $this->newLine();
        $this->renderPhysicalCounts($result);

        return self::SUCCESS;
    }

    private function renderPhysicalCounts(StockCheckResult $result): void
    {
        $this->info('Hasil hitung fisik untuk SKU & lokasi ini:');
        if ($result->counts->isEmpty()) {
            $this->line('  Tidak ada baris Hitung Fisik untuk kombinasi ini (01-gudang / Hitung Fisik).');
            $this->newLine();

            return;
        }

        $this->table(
            ['Ref', 'Status', 'Waktu hitung', 'Cakupan', 'Sistem saat itu', 'Dihitung', 'Selisih dicatat', 'File/Sheet/Baris'],
            $result->counts->map(fn ($count) => [
                $count->row_ref,
                $count->status,
                $count->counted_at,
                $count->bin_code !== null ? "Satu BIN ({$count->bin_code})" : 'Seluruh lokasi',
                $count->system_qty_at_time,
                $count->counted_qty,
                $count->recorded_diff,
                "{$count->source_file} / {$count->source_sheet} / {$count->source_row}",
            ])->all(),
        );

        $this->newLine();
        $this->info('Perbandingan hitung fisik vs program:');

        foreach ($result->comparisons as $comparison) {
            $count = $comparison['count'];

            if (! $comparison['comparable']) {
                $this->line("  - {$count->row_ref}: TIDAK DAPAT DIBANDINGKAN");
                foreach ($comparison['reasons'] as $reason) {
                    $this->line("      alasan: {$reason}");
                }

                continue;
            }

            $this->line("  - {$count->row_ref}: DAPAT DIBANDINGKAN");
            $this->line("      jumlah hitung fisik - jumlah program pada {$count->counted_at} = {$count->counted_qty} - {$comparison['program_qty']} = {$comparison['diff']}");
            if ($comparison['moves'] > 0) {
                $this->line("      catatan: ada {$comparison['moves']} mutasi antara waktu hitung dan waktu cek; angka program pada waktu cek = {$result->available} berbeda dari angka pada waktu hitung.");
            }
        }

        $this->newLine();
    }
}
