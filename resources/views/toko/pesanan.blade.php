@extends('toko.layout')

@section('breadcrumb', 'Cek Pesanan')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">Cek Pesanan</h1>
                @if ($result !== null && $result->order !== null)
                    <p class="mt-1 text-sm text-zinc-600">{{ $result->order->order_no }} · {{ $result->location->code ?? 'lokasi tidak tercatat' }}</p>
                @endif
            </div>
            <a href="{{ route('toko.index') }}" class="text-sm text-zinc-600 underline hover:text-zinc-900">Ubah pencarian</a>
        </div>

        @if ($result === null)
            <div class="rounded-lg border border-dashed border-zinc-300 bg-white p-8 text-center text-sm text-zinc-600">
                Pilih nomor pesanan di halaman ringkasan.
            </div>
        @elseif ($result->status === 'not_found')
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                <p class="font-medium">Pesanan {{ $nomor }} tidak ditemukan.</p>
                <p class="mt-1">Nomor tersedia: {{ implode(', ', array_slice($result->availableOrders, 0, 20)) }}{{ count($result->availableOrders) > 20 ? ', ...' : '' }}</p>
            </div>
        @else
            @php
                $order = $result->order;
                $badge = fn (string $label): string => match ($label) {
                    'BOLEH' => 'bg-green-100 text-green-800',
                    'TIDAK BOLEH' => 'bg-red-100 text-red-800',
                    default => 'bg-amber-100 text-amber-800',
                };
            @endphp

            <section class="rounded-lg border border-zinc-200 bg-white p-4">
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    <div><dt class="text-zinc-500">Nomor pesanan</dt><dd class="font-medium">{{ $order->order_no }}</dd></div>
                    <div><dt class="text-zinc-500">Lokasi</dt><dd class="font-medium">{{ $result->location !== null ? $result->location->code.' ('.$result->location->name.')' : 'tidak tercatat' }}</dd></div>
                    <div><dt class="text-zinc-500">Waktu pesan</dt><dd class="font-medium">{{ $order->ordered_at }} WIB</dd></div>
                    <div><dt class="text-zinc-500">Status pesanan</dt><dd class="font-medium">{{ $order->status_pesanan }}</dd></div>
                    <div><dt class="text-zinc-500">Status internal</dt><dd class="font-medium">{{ $order->status_internal }}</dd></div>
                    <div>
                        <dt class="text-zinc-500">Tanggal bayar</dt>
                        <dd class="font-medium {{ $order->paid_on === null ? 'text-amber-700' : '' }}">{{ $order->paid_on ?? 'Tidak ada di file (tanggal_bayar kosong)' }}</dd>
                    </div>
                    <div class="sm:col-span-2 lg:col-span-3"><dt class="text-zinc-500">Sumber data</dt><dd class="font-medium">{{ $order->source_file }} / {{ $order->source_sheet }} / baris {{ $order->source_row }}</dd></div>
                </dl>
            </section>

            <section class="rounded-lg border border-zinc-200 bg-white">
                <h2 class="px-4 pt-4 font-semibold">Item pesanan</h2>
                @if ($result->items->isEmpty())
                    <p class="px-4 py-3 text-sm text-zinc-600">Tidak ada baris item untuk pesanan ini (02-online / Item Online).</p>
                @else
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500">
                                <tr>
                                    <th class="px-4 py-2 font-medium">Ref</th>
                                    <th class="px-4 py-2 font-medium">SKU</th>
                                    <th class="px-4 py-2 font-medium">Jenis</th>
                                    <th class="px-4 py-2 font-medium">Ukuran</th>
                                    <th class="px-4 py-2 font-medium">Jumlah</th>
                                    <th class="px-4 py-2 font-medium">Retur</th>
                                    <th class="px-4 py-2 font-medium">Sumber</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100">
                                @foreach ($result->items as $item)
                                    <tr>
                                        <td class="px-4 py-2">{{ $item->external_ref }}</td>
                                        <td class="px-4 py-2">{{ $item->sku }}</td>
                                        <td class="px-4 py-2">{{ $item->jenis }}</td>
                                        <td class="px-4 py-2">{{ $item->ukuran }}</td>
                                        <td class="px-4 py-2">{{ $item->qty }}</td>
                                        <td class="px-4 py-2">{{ $item->returned_qty }}</td>
                                        <td class="px-4 py-2">{{ $item->source_file }} / {{ $item->source_sheet }} / {{ $item->source_row }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="rounded-lg border border-zinc-200 bg-white">
                <h2 class="px-4 pt-4 font-semibold">Kejadian tercatat (kronologis)</h2>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500">
                            <tr>
                                <th class="px-4 py-2 font-medium">Waktu (WIB)</th>
                                <th class="px-4 py-2 font-medium">Kejadian</th>
                                <th class="px-4 py-2 font-medium">Keterangan</th>
                                <th class="px-4 py-2 font-medium">Sumber</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                            @foreach ($result->events as $event)
                                <tr>
                                    <td class="px-4 py-2 whitespace-nowrap">{{ $event[0] }}</td>
                                    <td class="px-4 py-2">{{ $event[1] }}</td>
                                    <td class="px-4 py-2">{{ $event[2] }}</td>
                                    <td class="px-4 py-2">{{ $event[3] }} / {{ $event[4] }} / {{ $event[5] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="grid gap-4 lg:grid-cols-2">
                @foreach ([
                    ['heading' => 'KEPUTUSAN 1 - Pengambilan & Pengemasan Barang (Picking/Packing)', 'decision' => $result->picking],
                    ['heading' => 'KEPUTUSAN 2 - Penyerahan Barang ke Pelanggan atau Kurir (Handover)', 'decision' => $result->handover],
                ] as $card)
                    <div class="rounded-lg border border-zinc-200 bg-white p-4">
                        <h2 class="font-semibold">{{ $card['heading'] }}</h2>
                        <span class="mt-2 inline-block rounded-full px-3 py-1 text-sm font-semibold {{ $badge($card['decision'][0]) }}">{{ $card['decision'][0] }}</span>
                        <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-zinc-600">
                            @foreach ($card['decision'][1] as $reason)
                                <li>{{ $reason }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </section>

            @if ($result->cancellation !== [])
                <section class="rounded-lg border border-zinc-200 bg-white p-4">
                    <h2 class="font-semibold">Pembatalan / Retur</h2>
                    <div class="mt-3 space-y-4">
                        @foreach ($result->cancellation as $section)
                            <div>
                                <h3 class="text-sm font-medium text-zinc-900">{{ $section['heading'] }}</h3>
                                <ul class="mt-1 list-disc space-y-1 pl-5 text-sm text-zinc-600">
                                    @foreach ($section['lines'] as $line)
                                        <li>{{ $line }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ($result->dataNotes !== [])
                <section class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    <h2 class="font-semibold">Catatan kelengkapan data</h2>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach ($result->dataNotes as $note)
                            <li>{{ $note }}</li>
                        @endforeach
                    </ul>
                </section>
            @endif
        @endif
    </div>
@endsection
