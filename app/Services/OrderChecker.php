<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderChecker
{
    private const HANDED_OVER = ['SHIPPED', 'IN_TRANSIT', 'DELIVERED', 'COMPLETED', 'TO_CONFIRM_RECEIVE'];

    private const CANCELLED = ['CANCELLED', 'CANCEL', 'RETURNED', 'REFUNDED'];

    private const KNOWN_ORDER_STATUS = [
        'TO_CONFIRM_RECEIVE',
        'SHIPPED',
        'IN_TRANSIT',
        'DELIVERED',
        'CANCELLED',
        'COMPLETED',
        'AWAITING_COLLECTION',
        'PENDING',
        'PROCESSING',
    ];

    private const KNOWN_INTERNAL_STATUS = ['DONE', 'CANCEL'];

    public function check(string $orderNo): OrderCheckResult
    {
        $result = new OrderCheckResult;

        $order = DB::table('orders')->where('order_no', $orderNo)->first();
        if ($order === null) {
            $result->status = 'not_found';
            $result->availableOrders = array_values(array_map(
                fn($value): string => (string) $value,
                DB::table('orders')->orderBy('order_no')->pluck('order_no')->all(),
            ));

            return $result;
        }
        $result->order = $order;

        $result->location = $order->pickup_location_id !== null
            ? DB::table('locations')->where('id', $order->pickup_location_id)->first()
            : null;

        $result->items = DB::table('order_items')
            ->join('items', 'items.id', '=', 'order_items.item_id')
            ->select('order_items.*', 'items.sku', 'items.jenis', 'items.ukuran')
            ->where('order_items.order_id', $order->id)
            ->orderBy('order_items.id')
            ->get();

        $result->events = $this->buildEvents($order);

        $result->returns = DB::table('order_events')
            ->where('order_id', $order->id)
            ->where('event_type', 'retur_online')
            ->orderBy('event_at')
            ->get();

        $result->proses = DB::table('order_events')
            ->join('order_items', 'order_items.id', '=', 'order_events.order_item_id')
            ->select('order_events.*', 'order_items.external_ref as item_ref')
            ->where('order_events.order_id', $order->id)
            ->where('order_events.event_type', 'proses_online')
            ->orderBy('order_events.event_at')
            ->get();

        $result->movements = DB::table('stock_movements')
            ->join('items', 'items.id', '=', 'stock_movements.item_id')
            ->select('stock_movements.*', 'items.sku')
            ->where('stock_movements.order_id', $order->id)
            ->orderBy('stock_movements.event_at')
            ->get();

        $result->cancelled = in_array($order->status_pesanan, self::CANCELLED, true)
            || in_array($order->status_internal, self::CANCELLED, true)
            || $result->returns->contains(fn($r) => in_array(strtoupper((string) $r->outcome), ['CANCEL', 'RETURN', 'REFUND'], true));
        $result->handedOver = in_array($order->status_pesanan, self::HANDED_OVER, true);
        $result->packed = $result->proses->contains(fn($p) => $p->packed_at !== null);
        $result->paid = $order->paid_on !== null;
        $result->unknownStatus = ! in_array($order->status_pesanan, self::KNOWN_ORDER_STATUS, true)
            || ! in_array($order->status_internal, self::KNOWN_INTERNAL_STATUS, true);

        $result->picking = $this->pickingDecision($order, $result->items, $result->cancelled, $result->handedOver, $result->packed, $result->location);
        $result->handover = $this->handoverDecision($order, $result->cancelled, $result->handedOver, $result->packed, $result->paid, $result->unknownStatus);

        if ($result->cancelled || $result->returns->isNotEmpty()) {
            $result->cancellation = $this->cancellationSections($order, $result->returns, $result->proses, $result->movements);
        }

        $result->dataNotes = $this->buildDataNotes($result->items, $result->proses, $result->movements, $result->returns);

        return $result;
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: int}>
     */
    private function buildEvents(\stdClass $order): array
    {
        /** @var array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: int}> $events */
        $events = [];

        $events[] = [
            $order->ordered_at,
            'Pesanan dibuat',
            "status_pesanan={$order->status_pesanan}; status_internal={$order->status_internal}; tanggal_bayar=" . ($order->paid_on ?? 'kosong'),
            $order->source_file,
            $order->source_sheet,
            $order->source_row,
        ];

        if ($order->recorded_at !== null) {
            $events[] = [
                $order->recorded_at,
                'Status pesanan dicatat',
                "status_pesanan={$order->status_pesanan}; status_internal={$order->status_internal}",
                $order->source_file,
                $order->source_sheet,
                $order->source_row,
            ];
        }

        $proses = DB::table('order_events')
            ->where('order_id', $order->id)
            ->where('event_type', 'proses_online')
            ->orderBy('event_at')
            ->get();

        foreach ($proses as $p) {
            if ($p->event_at !== null) {
                $events[] = [
                    $p->event_at,
                    "Proses online {$p->event_ref}",
                    "status={$p->status}; qty={$p->qty}",
                    $p->source_file,
                    $p->source_sheet,
                    $p->source_row,
                ];
            }
            if ($p->packed_at !== null) {
                $events[] = [
                    $p->packed_at,
                    'Barang dikemas',
                    "waktu_kemas {$p->event_ref}",
                    $p->source_file,
                    $p->source_sheet,
                    $p->source_row,
                ];
            }
            if ($p->changed_at !== null) {
                $events[] = [
                    $p->changed_at,
                    'Status proses diubah',
                    "{$p->event_ref} -> status={$p->status}",
                    $p->source_file,
                    $p->source_sheet,
                    $p->source_row,
                ];
            }
            if ($p->stock_effect_at !== null) {
                $events[] = [
                    $p->stock_effect_at,
                    'Efek stok tercatat',
                    $p->event_ref,
                    $p->source_file,
                    $p->source_sheet,
                    $p->source_row,
                ];
            }
        }

        $returns = DB::table('order_events')
            ->where('order_id', $order->id)
            ->where('event_type', 'retur_online')
            ->orderBy('event_at')
            ->get();

        foreach ($returns as $r) {
            if ($r->event_at !== null) {
                $events[] = [
                    $r->event_at,
                    "Retur {$r->event_ref}",
                    'status=' . ($r->status ?? '-') . '; hasil_proses=' . ($r->outcome ?? '-'),
                    $r->source_file,
                    $r->source_sheet,
                    $r->source_row,
                ];
            }
            if ($r->finished_at !== null) {
                $events[] = [
                    $r->finished_at,
                    'Retur selesai',
                    "{$r->event_ref}; hasil_proses=" . ($r->outcome ?? '-'),
                    $r->source_file,
                    $r->source_sheet,
                    $r->source_row,
                ];
            }
        }

        $movements = DB::table('stock_movements')
            ->where('order_id', $order->id)
            ->orderBy('event_at')
            ->get();

        foreach ($movements as $m) {
            if ($m->event_at !== null) {
                $events[] = [
                    $m->event_at,
                    'Mutasi stok ' . $m->movement_type,
                    ($m->quantity > 0 ? '+' : '') . $m->quantity . " ({$m->source_ref}); status={$m->status}; masuk_laporan={$m->recorded_at}",
                    $m->source_file,
                    $m->source_sheet,
                    $m->source_row,
                ];
            }
        }

        usort($events, fn(array $a, array $b): int => strcmp((string) $a[0], (string) $b[0]));

        return $events;
    }

    /**
     * @param  Collection<int, \stdClass>  $items
     * @return array{0: string, 1: array<int, string>}
     */
    private function pickingDecision(
        \stdClass $order,
        Collection $items,
        bool $cancelled,
        bool $handedOver,
        bool $packed,
        ?\stdClass $location,
    ): array {
        if ($cancelled) {
            return ['TIDAK BOLEH', [
                "Pesanan berstatus {$order->status_pesanan} / internal {$order->status_internal} dan/atau punya retur yang hasilnya membatalkan pesanan.",
                'Mengambil/mengemas barang untuk pesanan yang sudah dibatalkan berisiko barang keluar tanpa pesanan yang sah.',
            ]];
        }

        if ($handedOver) {
            return ['TIDAK BOLEH', [
                "Status pesanan {$order->status_pesanan} menunjukkan barang sudah keluar/diserahkan.",
                'Tidak ada yang perlu diambil atau dikemas lagi.',
            ]];
        }

        if ($packed) {
            return ['TIDAK BOLEH', [
                'Barang sudah tercatat dikemas (kolom waktu_kemas pada 02-online / Proses Online terisi).',
                'Pengambilan/pengemasan tidak perlu diulang; lanjutkan ke pemeriksaan penyerahan.',
            ]];
        }

        if ($items->isEmpty()) {
            return ['BELUM BISA DIPASTIKAN', [
                'Tidak ada baris item pesanan di 02-online / Item Online.',
                'Data yang kurang: daftar item pesanan beserta SKU dan jumlahnya.',
            ]];
        }

        if ($location === null) {
            return ['BELUM BISA DIPASTIKAN', [
                'Lokasi pengambilan pesanan tidak tercatat.',
                'Data yang kurang: kolom lokasi pada 02-online / Pesanan Online.',
            ]];
        }

        $at = Carbon::now();
        $problems = [];
        $missing = [];

        foreach ($items as $item) {
            $result = $this->stockAt((int) $item->item_id, (int) $location->id, $at);
            if ($result['reason'] !== null) {
                $missing[] = "{$item->sku}: {$result['reason']}";

                continue;
            }
            $needed = (int) $item->qty - (int) $item->returned_qty;
            if ($needed > $result['qty']) {
                $problems[] = "{$item->sku} butuh {$needed}, tercatat tersedia {$result['qty']} di {$location->code}";
            }
        }

        if ($missing !== []) {
            return ['BELUM BISA DIPASTIKAN', array_merge($missing, [
                'Data yang kurang: stok awal atau mutasi yang menutup seluruh periode untuk item di atas.',
            ])];
        }

        if ($problems !== []) {
            return ['TIDAK BOLEH', array_merge($problems, [
                'Stok menurut catatan tidak mencukupi untuk memulai pengambilan/pengemasan.',
            ])];
        }

        return ['BOLEH', [
            "Pesanan aktif (status {$order->status_pesanan}) dan tidak ada pembatalan/retur yang membatalkan.",
            'Seluruh item punya stok tercatat yang cukup di ' . $location->code . ' per ' . $at->format('Y-m-d H:i:s') . ' WIB.',
        ]];
    }

    /**
     * @return array{0: string, 1: array<int, string>}
     */
    private function handoverDecision(
        \stdClass $order,
        bool $cancelled,
        bool $handedOver,
        bool $packed,
        bool $paid,
        bool $unknownStatus,
    ): array {
        if ($cancelled) {
            return ['TIDAK BOLEH', [
                "Pesanan berstatus {$order->status_pesanan} / internal {$order->status_internal} dan/atau ada retur dengan hasil CANCEL.",
                'Menyerahkan barang pada pesanan batal/retur berisiko barang keluar tanpa hak.',
            ]];
        }

        if ($handedOver) {
            return ['TIDAK BOLEH', [
                "Status pesanan {$order->status_pesanan} menunjukkan barang sudah keluar/diserahkan (SHIPPED/IN_TRANSIT/DELIVERED/COMPLETED/TO_CONFIRM_RECEIVE).",
                'Menyerahkan lagi berisiko penyerahan ganda.',
            ]];
        }

        $reasons = [];

        if (! $paid) {
            $reasons[] = 'Tidak ada bukti pembayaran: kolom tanggal_bayar kosong pada 02-online / Pesanan Online.';
            $reasons[] = 'Klaim pelanggan "sudah membayar" bukan bukti transaksi; perlu cek mutasi/riwayat pembayaran.';
        }
        if (! $packed) {
            $reasons[] = 'Belum ada kejadian pengemasan (waktu_kemas kosong) pada 02-online / Proses Online.';
        }
        if ($unknownStatus) {
            $unknowns = [];
            if (! in_array($order->status_pesanan, self::KNOWN_ORDER_STATUS, true)) {
                $unknowns[] = "status_pesanan={$order->status_pesanan}";
            }
            if (! in_array($order->status_internal, self::KNOWN_INTERNAL_STATUS, true)) {
                $unknowns[] = "status_internal={$order->status_internal}";
            }
            $reasons[] = 'Status di luar daftar yang dipahami program: ' . implode(', ', $unknowns) . '. Perlu dicek ke sistem online.';
        }

        if ($reasons !== []) {
            return ['BELUM BISA DIPASTIKAN', $reasons];
        }

        return ['BOLEH', [
            'Pembayaran tercatat (tanggal_bayar ' . $order->paid_on . ').',
            'Barang tercatat sudah dikemas.',
            'Pesanan tidak dibatalkan/retur dan belum pernah diserahkan menurut status.',
        ]];
    }

    /**
     * @param  Collection<int, \stdClass>  $returns
     * @param  Collection<int, \stdClass>  $proses
     * @param  Collection<int, \stdClass>  $movements
     * @return array<int, array{heading: string, lines: array<int, string>}>
     */
    private function cancellationSections(
        \stdClass $order,
        Collection $returns,
        Collection $proses,
        Collection $movements,
    ): array {
        $prosesLines = [];

        if ($proses->isEmpty()) {
            $prosesLines[] = 'Tidak ada baris Proses Online untuk pesanan ini: tidak ada bukti barang pernah diambil/dikemas.';
        }

        foreach ($proses as $p) {
            $prosesLines[] = "{$p->event_ref} / item {$p->item_ref}: status={$p->status}, waktu_catat={$p->event_at}, waktu_kemas=" . ($p->packed_at ?? 'kosong');
        }

        if ($movements->isEmpty()) {
            $prosesLines[] = 'Tidak ada mutasi stok (01-gudang / Aktivitas) yang tertaut ke pesanan ini: tidak ada bukti stok keluar.';
        }

        foreach ($movements as $m) {
            $prosesLines[] = "Mutasi {$m->source_ref} ({$m->sku}) {$m->movement_type} qty " . ($m->quantity > 0 ? '+' : '') . "{$m->quantity} pada {$m->event_at}; masuk laporan {$m->recorded_at}.";
        }

        $prosesLines[] = 'Tidak ada baris bukti fisik barang kembali ke gudang pada keempat file.';

        $paymentLines = [];
        $paymentLines[] = $order->paid_on === null
            ? 'Tidak ada bukti pembayaran diterima: tanggal_bayar kosong.'
            : "Tanggal bayar tercatat: {$order->paid_on}.";

        if ($returns->isEmpty()) {
            $paymentLines[] = 'Tidak ada baris Retur Online: tidak ada catatan refund.';
        }

        foreach ($returns as $r) {
            $paymentLines[] = "{$r->event_ref}: jenis=" . ($r->category ?? '-') . ", status={$r->status}, hasil_proses={$r->outcome}, dicatat={$r->event_at}, selesai=" . ($r->finished_at ?? 'kosong');
        }

        return [
            ['heading' => 'Status proses barang yang didukung data:', 'lines' => $prosesLines],
            ['heading' => 'Status pembayaran / refund yang didukung data:', 'lines' => $paymentLines],
            ['heading' => 'Yang belum diketahui / perlu dicek staf:', 'lines' => [
                'Bukti transfer/refund (nominal dan mutasi rekening) tidak ada di keempat file.',
                'Bukti fisik barang: apakah barang masih di gudang, sudah dikirim, atau sudah kembali.',
                'Apakah baris kasir terkait (jika ada) benar-benar untuk pesanan ini; file kasir tidak memuat nomor pesanan.',
            ]],
        ];
    }

    /**
     * @param  Collection<int, \stdClass>  $items
     * @param  Collection<int, \stdClass>  $proses
     * @param  Collection<int, \stdClass>  $movements
     * @param  Collection<int, \stdClass>  $returns
     * @return array<int, string>
     */
    private function buildDataNotes(
        Collection $items,
        Collection $proses,
        Collection $movements,
        Collection $returns,
    ): array {
        $notes = [];

        $doneProses = $proses->filter(fn($p) => in_array((string) $p->status, ['DONE', 'DONE ONLINE', 'PACKED'], true));
        $withoutStock = $doneProses->filter(function ($p) use ($movements) {
            foreach ($movements as $m) {
                if (str_contains((string) $m->notes, (string) $p->event_ref)) {
                    return false;
                }
            }

            return true;
        });
        if ($withoutStock->isNotEmpty()) {
            $notes[] = 'Proses ' . implode(', ', $withoutStock->pluck('event_ref')->all()) . ' berstatus selesai, tetapi TIDAK ada baris mutasi stok tertaut di 01-gudang / Aktivitas. Stok bisa belum berkurang atau file mutasinya belum dikirim.';
        }

        $knownProses = ['DONE', 'INSTOCK', 'DONE ONLINE'];
        $oddProses = $proses->reject(fn($p) => in_array((string) $p->status, $knownProses, true));
        if ($oddProses->isNotEmpty()) {
            $notes[] = 'Status Proses Online di luar DONE/INSTOCK: ' . $oddProses->map(fn($p) => "{$p->event_ref}={$p->status}")->implode(', ') . '.';
        }

        $returned = $items->where('returned_qty', '>', 0);
        if ($returned->isNotEmpty() && $returns->isEmpty()) {
            $notes[] = 'Item mencatat jumlah_retur > 0 tetapi tidak ada baris Retur Online.';
        }

        return $notes;
    }

    /**
     * @return array{qty: int, reason: string|null}
     */
    private function stockAt(int $itemId, int $locationId, Carbon $at): array
    {
        $hasOpening = DB::table('stock_movements')
            ->where('item_id', $itemId)
            ->where('location_id', $locationId)
            ->where('movement_type', 'stock_awal')
            ->where('event_at', '<=', $at->format('Y-m-d H:i:s'))
            ->exists();

        if (! $hasOpening) {
            return ['qty' => 0, 'reason' => 'stok awal tidak tercatat untuk lokasi ini'];
        }

        $qty = (int) DB::table('stock_movements')
            ->where('item_id', $itemId)
            ->where('location_id', $locationId)
            ->where('affects_stock', true)
            ->where('status', 'active')
            ->where('event_at', '<=', $at->format('Y-m-d H:i:s'))
            ->sum('quantity');

        return ['qty' => $qty, 'reason' => null];
    }
}
