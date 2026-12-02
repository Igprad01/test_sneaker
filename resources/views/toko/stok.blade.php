@extends('toko.layout')

@section('breadcrumb', 'Cek Stok')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">Cek Stok</h1>
                @if ($result !== null && $result->item !== null && $result->location !== null)
                    <p class="mt-1 text-sm text-zinc-600">
                        {{ $result->item->sku }} · {{ $result->item->jenis }} · ukuran {{ $result->item->ukuran }} ·
                        {{ $result->location->code }} ({{ $result->location->name }}) ·
                        {{ $result->at->format('Y-m-d H:i:s') }} WIB
                    </p>
                @endif
            </div>
            <a href="{{ route('toko.index') }}" class="text-sm text-zinc-600 underline hover:text-zinc-900">Ubah pencarian</a>
        </div>

        @if ($result === null)
            <div class="rounded-lg border border-dashed border-zinc-300 bg-white p-8 text-center text-sm text-zinc-600">
                Pilih SKU, lokasi, dan waktu di halaman ringkasan.
            </div>
        @elseif ($result->status === 'invalid_time')
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                <p class="font-medium">Format waktu tidak valid.</p>
                <p class="mt-1">Gunakan format <code>YYYY-MM-DD HH:MM:SS</code> (WIB). Diterima:
                    {{ $input['waktu'] ?? '-' }}</p>
            </div>
        @elseif ($result->status === 'sku_not_found')
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                <p class="font-medium">SKU {{ $input['sku'] ?? '-' }} tidak ditemukan.</p>
                <p class="mt-1">SKU tersedia ({{ count($result->availableSkus) }}):
                    {{ implode(', ', array_slice($result->availableSkus, 0, 30)) }}{{ count($result->availableSkus) > 30 ? ', ...' : '' }}
                </p>
            </div>
        @elseif ($result->status === 'location_not_found')
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                <p class="font-medium">Lokasi {{ $input['lokasi'] ?? '-' }} tidak ditemukan.</p>
                <p class="mt-1">Lokasi tersedia: {{ implode(', ', $result->availableLocations) }}</p>
            </div>
        @else
            @if ($result->nullTimeCount > 0)
                <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    Ada {{ $result->nullTimeCount }} mutasi yang mengubah stok tetapi tidak punya waktu kejadian; mutasi
                    ini diabaikan.
                </div>
            @endif

            @if ($result->status === 'no_opening')
                <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    <p class="font-medium">Angka tidak dapat dihitung.</p>
                    <p class="mt-1">Stok awal untuk SKU ini di lokasi ini tidak tercatat pada waktu yang diminta.</p>
                    <p class="mt-1">Stok awal paling awal yang ada untuk kombinasi ini:
                        {{ $result->firstOpening ?? 'tidak ada sama sekali' }}</p>
                </div>
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="rounded-lg border border-zinc-200 bg-white p-4">
                        <div class="text-xs uppercase tracking-wide text-zinc-500">Unit dapat dijual</div>
                        <div class="mt-1 text-3xl font-semibold">{{ $result->available }} unit</div>
                        <p class="mt-1 text-sm text-zinc-600">Menurut catatan sampai
                            {{ $result->at->format('Y-m-d H:i:s') }} WIB.</p>
                    </div>
                    <div class="rounded-lg border border-zinc-200 bg-white p-4 text-sm text-zinc-600">
                        <p class="font-medium text-zinc-900">Rumus</p>
                        <p class="mt-1">stok awal + SUM(quantity) mutasi dengan affects_stock=1, status=active, dan
                            event_at &le; waktu cek.</p>
                    </div>
                </div>

                @if ($result->available < 0)
                    <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                        Hasil negatif: data mutasi menunjukkan lebih banyak barang keluar daripada yang tercatat masuk.
                    </div>
                @endif

                <section class="rounded-lg border border-zinc-200 bg-white p-4 text-sm text-zinc-600">
                    <h2 class="font-semibold text-zinc-900">Asumsi</h2>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        <li>Stok Awal (00-referensi / Stok Awal) adalah saldo pembuka per
                            {{ $result->firstOpening ?? '-' }}.</li>
                        <li>Hanya Aktivitas dengan mengubah_stok=1 dan status=active yang dijumlahkan.</li>
                        <li>Baris dengan mengubah_stok=0 (seperti reserved) tidak mengurangi stok.</li>
                        <li>Saldo BIN adalah snapshot bukti, bukan mutasi; {{ $result->snapshots }} baris tidak
                            dijumlahkan.</li>
                        <li>Item Kasir/Item Online tidak dijumlahkan ulang karena efeknya sudah ada di Aktivitas.</li>
                        @if ($result->excluded > 0)
                            <li>{{ $result->excluded }} baris berstatus selain active tidak dijumlahkan.</li>
                        @endif
                    </ul>
                </section>

                <section class="rounded-lg border border-zinc-200 bg-white">
                    <h2 class="px-4 pt-4 font-semibold">Rincian ledger ({{ $result->ledger->count() }} baris)</h2>
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500">
                                <tr>
                                    <th class="px-4 py-2 font-medium">Waktu (WIB)</th>
                                    <th class="px-4 py-2 font-medium">Tipe</th>
                                    <th class="px-4 py-2 font-medium">Delta</th>
                                    <th class="px-4 py-2 font-medium">Saldo</th>
                                    <th class="px-4 py-2 font-medium">Ref</th>
                                    <th class="px-4 py-2 font-medium">Status</th>
                                    <th class="px-4 py-2 font-medium">File / Sheet / Baris</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100">
                                @php($running = 0)
                                @foreach ($result->ledger as $row)
                                    @php($running += (int) $row->quantity)
                                    <tr>
                                        <td class="px-4 py-2 whitespace-nowrap">{{ $row->event_at }}</td>
                                        <td class="px-4 py-2">{{ $row->movement_type }}</td>
                                        <td class="px-4 py-2 {{ $row->quantity < 0 ? 'text-red-700' : 'text-green-700' }}">
                                            {{ $row->quantity > 0 ? '+' : '' }}{{ $row->quantity }}</td>
                                        <td class="px-4 py-2 font-medium">{{ $running }}</td>
                                        <td class="px-4 py-2">{{ $row->source_ref ?? '-' }}</td>
                                        <td class="px-4 py-2">{{ $row->status }}</td>
                                        <td class="px-4 py-2">{{ $row->source_file }} / {{ $row->source_sheet }} /
                                            {{ $row->source_row }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="border-t border-zinc-200 bg-zinc-50 font-semibold text-zinc-900">
                                <tr>
                                    <td colspan="2" class="px-4 py-2">Stok terakhir (SUM Delta)</td>
                                    <td class="px-4 py-2">{{ $result->available }}</td>
                                    <td class="px-4 py-2">{{ $result->available }} unit</td>
                                    <td colspan="3" class="px-4 py-2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </section>
            @endif

            <section class="rounded-lg border border-zinc-200 bg-white p-4">
                <h2 class="font-semibold">Hitung fisik</h2>
                @if ($result->counts->isEmpty())
                    <p class="mt-2 text-sm text-zinc-600">Tidak ada baris Hitung Fisik untuk kombinasi ini (01-gudang /
                        Hitung Fisik).</p>
                @else
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500">
                                <tr>
                                    <th class="px-3 py-2 font-medium">Ref</th>
                                    <th class="px-3 py-2 font-medium">Status</th>
                                    <th class="px-3 py-2 font-medium">Waktu hitung</th>
                                    <th class="px-3 py-2 font-medium">Cakupan</th>
                                    <th class="px-3 py-2 font-medium">Sistem saat itu</th>
                                    <th class="px-3 py-2 font-medium">Dihitung</th>
                                    <th class="px-3 py-2 font-medium">Selisih dicatat</th>
                                    <th class="px-3 py-2 font-medium">Sumber</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100">
                                @foreach ($result->counts as $count)
                                    <tr>
                                        <td class="px-3 py-2">{{ $count->row_ref }}</td>
                                        <td class="px-3 py-2">{{ $count->status }}</td>
                                        <td class="px-3 py-2 whitespace-nowrap">{{ $count->counted_at }}</td>
                                        <td class="px-3 py-2">
                                            {{ $count->bin_code !== null ? 'Satu BIN (' . $count->bin_code . ')' : 'Seluruh lokasi' }}
                                        </td>
                                        <td class="px-3 py-2">{{ $count->system_qty_at_time }}</td>
                                        <td class="px-3 py-2">{{ $count->counted_qty }}</td>
                                        <td class="px-3 py-2">{{ $count->recorded_diff }}</td>
                                        <td class="px-3 py-2">{{ $count->source_file }} / {{ $count->source_sheet }} /
                                            {{ $count->source_row }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <h3 class="mt-4 text-sm font-semibold">Perbandingan dengan program</h3>
                    <div class="mt-2 space-y-3">
                        @foreach ($result->comparisons as $comparison)
                            @php($count = $comparison['count'])
                            <div class="rounded-md border border-zinc-200 p-3 text-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium">{{ $count->row_ref }}</span>
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-medium {{ $comparison['comparable'] ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $comparison['comparable'] ? 'DAPAT DIBANDINGKAN' : 'TIDAK DAPAT DIBANDINGKAN' }}
                                    </span>
                                </div>
                                @if ($comparison['comparable'])
                                    <p class="mt-2 text-zinc-600">Hitung fisik - program pada {{ $count->counted_at }}:
                                        {{ $count->counted_qty }} - {{ $comparison['program_qty'] }} = <span
                                            class="font-medium text-zinc-900">{{ $comparison['diff'] }}</span></p>
                                    @if ($comparison['moves'] > 0)
                                        <p class="mt-1 text-zinc-600">Ada {{ $comparison['moves'] }} mutasi antara waktu
                                            hitung dan waktu cek; angka program pada waktu cek = {{ $result->available }}.
                                        </p>
                                    @endif
                                @else
                                    <ul class="mt-2 list-disc space-y-1 pl-5 text-zinc-600">
                                        @foreach ($comparison['reasons'] as $reason)
                                            <li>{{ $reason }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif
    </div>
@endsection
