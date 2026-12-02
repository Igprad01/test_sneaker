<?php

namespace App\Console\Commands;

use App\Services\OrderChecker;
use Illuminate\Console\Command;

class TokoCekPesanan extends Command
{
    protected $signature = 'toko:cek-pesanan {nomor_pesanan}';

    protected $description = 'Tampilkan item, kejadian, dan dua keputusan untuk satu pesanan online';

    public function handle(OrderChecker $checker): int
    {
        $orderNo = trim((string) $this->argument('nomor_pesanan'));
        $result = $checker->check($orderNo);

        $order = $result->order;
        if ($order === null) {
            $this->error("Pesanan '{$orderNo}' tidak ditemukan.");
            $this->line('Nomor pesanan tersedia: '.implode(', ', array_slice($result->availableOrders, 0, 20)).(count($result->availableOrders) > 20 ? ', ...' : ''));

            return self::FAILURE;
        }

        $location = $result->location;

        $this->info('Cek Pesanan Toko Langkah');
        $this->line("Nomor pesanan : {$order->order_no}");
        $this->line('Lokasi        : '.($location !== null ? "{$location->code} ({$location->name})" : 'tidak tercatat'));
        $this->line("Waktu pesan   : {$order->ordered_at} WIB");
        $this->line("Status pesanan: {$order->status_pesanan}");
        $this->line("Status internal: {$order->status_internal}");
        $this->line('Tanggal bayar : '.($order->paid_on ?? 'TIDAK ADA di file (kolom tanggal_bayar kosong)'));
        $this->line("Sumber data   : {$order->source_file} / {$order->source_sheet} / baris {$order->source_row}");
        $this->newLine();

        $this->info('Item pesanan:');
        if ($result->items->isEmpty()) {
            $this->line('  TIDAK ADA baris item untuk pesanan ini (02-online / Item Online).');
        } else {
            $this->table(
                ['Ref', 'SKU', 'Jenis', 'Ukuran', 'Jumlah', 'Retur', 'File', 'Sheet', 'Baris'],
                $result->items->map(fn ($item) => [
                    $item->external_ref, $item->sku, $item->jenis, $item->ukuran,
                    $item->qty, $item->returned_qty,
                    $item->source_file, $item->source_sheet, $item->source_row,
                ])->all(),
            );
        }
        $this->newLine();

        $this->info('Kejadian tercatat (kronologis):');
        $this->table(
            ['Waktu (WIB)', 'Kejadian', 'Keterangan', 'File', 'Sheet', 'Baris'],
            $result->events,
        );
        $this->newLine();

        $this->info('KEPUTUSAN 1 - Pengambilan & Pengemasan Barang (Picking/Packing)');
        $this->line("  {$result->picking[0]}");
        foreach ($result->picking[1] as $line) {
            $this->line('  - '.$line);
        }
        $this->newLine();

        $this->info('KEPUTUSAN 2 - Penyerahan Barang ke Pelanggan atau Kurir (Handover)');
        $this->line("  {$result->handover[0]}");
        foreach ($result->handover[1] as $line) {
            $this->line('  - '.$line);
        }
        $this->newLine();

        if ($result->cancellation !== []) {
            $this->info('Pembatalan / Retur:');
            foreach ($result->cancellation as $section) {
                $this->line('  '.$section['heading']);
                foreach ($section['lines'] as $line) {
                    $this->line('  - '.$line);
                }
            }
            $this->newLine();
        }

        if ($result->dataNotes !== []) {
            $this->info('Catatan kelengkapan data:');
            foreach ($result->dataNotes as $note) {
                $this->line('  - '.$note);
            }
            $this->newLine();
        }

        return self::SUCCESS;
    }
}
