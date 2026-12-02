@extends('toko.layout')

@section('content')
    <div class="space-y-6">
        @if (session('import'))
            @php($summary = session('import'))
            <div class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-900">
                <p class="font-medium">Impor selesai: {{ $summary['inserted'] }} baris baru, {{ $summary['updated'] ?? 0 }}
                    baris diperbarui, {{ $summary['skipped'] }} baris sama dilewati.</p>
                @if (!empty($summary['processed']))
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-xs text-green-800">
                        @foreach ($summary['processed'] as $entry)
                            <li>{{ $entry['file'] }} / {{ $entry['sheet'] }}: {{ $entry['rows'] }} baris</li>
                        @endforeach
                    </ul>
                @endif
                @if (count($summary['warnings']) > 0)
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach ($summary['warnings'] as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        @if (session('error'))
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900">{{ session('error') }}</div>
        @endif

        @if ($errors->any())
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-900">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section>
            <h1 class="text-2xl font-semibold">Rekonsiliasi Stok & Pesanan</h1>
        </section>

        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            @foreach ([['label' => 'Item', 'value' => $counts['items']], ['label' => 'Lokasi', 'value' => $counts['locations']], ['label' => 'Pesanan', 'value' => $counts['orders']], ['label' => 'Mutasi stok', 'value' => $counts['stock_movements']], ['label' => 'Total stok aktif', 'value' => $counts['total_stock']]] as $stat)
                <div class="rounded-lg border border-zinc-200 bg-white p-4">
                    <div class="text-xs uppercase tracking-wide text-zinc-500">{{ $stat['label'] }}</div>
                    <div class="mt-1 text-2xl font-semibold">{{ number_format($stat['value'], 0, ',', '.') }}</div>
                </div>
            @endforeach
        </section>

        <section class="rounded-lg border border-zinc-200 bg-white p-4">
            <h2 class="font-semibold">Impor Manual (File Excel Eksternal)</h2>
            <p class="mt-1 text-sm text-zinc-600">Pilih file Excel eksternal dari perangkat Anda (format <code
                    class="rounded bg-zinc-100 px-1">.xlsx</code>). Untuk database kosong, unggah keempat file sekaligus;
                jika master data sudah masuk, Anda bisa mengunggah file tertentu saja (mis. hanya file Gudang atau Kasir
                terbaru).</p>
            <form method="POST" action="{{ route('toko.import') }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm">
                        <span class="font-medium text-zinc-700">1. Referensi</span>
                        <span class="block text-xs text-zinc-500">Sheet: Lokasi, Produk, Stok Awal</span>
                        <input type="file" name="referensi" accept=".xlsx,.xls"
                            class="mt-1 block w-full rounded-md border border-zinc-300 bg-white px-3 py-1.5 text-sm file:mr-3 file:rounded file:border-0 file:bg-zinc-100 file:px-2.5 file:py-1 file:text-xs file:font-medium">
                    </label>
                    <label class="block text-sm">
                        <span class="font-medium text-zinc-700">2. Gudang</span>
                        <span class="block text-xs text-zinc-500">Sheet: Saldo BIN, Aktivitas, Hitung Fisik</span>
                        <input type="file" name="gudang" accept=".xlsx,.xls"
                            class="mt-1 block w-full rounded-md border border-zinc-300 bg-white px-3 py-1.5 text-sm file:mr-3 file:rounded file:border-0 file:bg-zinc-100 file:px-2.5 file:py-1 file:text-xs file:font-medium">
                    </label>
                    <label class="block text-sm">
                        <span class="font-medium text-zinc-700">3. Pesanan Online</span>
                        <span class="block text-xs text-zinc-500">Sheet: Pesanan Online, Item Online, Proses Online, Retur
                            Online</span>
                        <input type="file" name="online" accept=".xlsx,.xls"
                            class="mt-1 block w-full rounded-md border border-zinc-300 bg-white px-3 py-1.5 text-sm file:mr-3 file:rounded file:border-0 file:bg-zinc-100 file:px-2.5 file:py-1 file:text-xs file:font-medium">
                    </label>
                    <label class="block text-sm">
                        <span class="font-medium text-zinc-700">4. Kasir</span>
                        <span class="block text-xs text-zinc-500">Sheet: Penjualan Kasir, Item Kasir</span>
                        <input type="file" name="kasir" accept=".xlsx,.xls"
                            class="mt-1 block w-full rounded-md border border-zinc-300 bg-white px-3 py-1.5 text-sm file:mr-3 file:rounded file:border-0 file:bg-zinc-100 file:px-2.5 file:py-1 file:text-xs file:font-medium">
                    </label>
                </div>
                <button type="submit"
                    class="rounded-md bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700">Unggah &amp;
                    Impor</button>
            </form>
            @if ($lastRun)
                <p class="mt-3 text-xs text-zinc-500">Impor terakhir ({{ $lastRun->source_dir }})
                    {{ $lastRun->finished_at }}: {{ $lastRun->rows_inserted }} baris baru,
                    {{ $lastRun->rows_updated ?? 0 }} baris diperbarui, {{ $lastRun->rows_skipped }}
                    sama dilewati.</p>
            @endif
        </section>

        <section class="grid gap-4 lg:grid-cols-2">
            <form method="GET" action="{{ route('toko.stok') }}" class="rounded-lg border border-zinc-200 bg-white p-4">
                <h2 class="font-semibold">Cek Stok</h2>
                <div class="mt-3 space-y-3">
                    <label class="block text-sm">
                        <span class="text-zinc-600">SKU</span>
                        <select name="sku" required
                            class="mt-1 w-full rounded-md border border-zinc-300 bg-white px-3 py-2">
                            @if ($items->isEmpty())
                                <option value="" disabled selected>Belum ada data SKU</option>
                            @endif
                            @foreach ($items as $item)
                                <option value="{{ $item->sku }}" @selected(request('sku') === $item->sku)>{{ $item->sku }} -
                                    {{ $item->jenis }} ({{ $item->ukuran }})</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm">
                        <span class="text-zinc-600">Lokasi</span>
                        <select name="lokasi" required
                            class="mt-1 w-full rounded-md border border-zinc-300 bg-white px-3 py-2">
                            @if ($locations->isEmpty())
                                <option value="" disabled selected>Belum ada data lokasi</option>
                            @endif
                            @foreach ($locations as $location)
                                <option value="{{ $location->code }}" @selected(request('lokasi') === $location->code)>{{ $location->code }} -
                                    {{ $location->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="block text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <label for="input-waktu" class="text-zinc-600">Waktu (WIB)</label>
                            <button type="button" id="btn-waktu-sekarang"
                                class="text-xs font-medium text-zinc-700 underline hover:text-zinc-900">Gunakan waktu
                                sekarang</button>
                        </div>
                        @php($waktuValue = str_replace(' ', 'T', (string) request('waktu', $defaultWaktu)))
                        <input id="input-waktu" type="datetime-local" step="1" name="waktu" required
                            value="{{ $waktuValue }}"
                            class="mt-1 w-full rounded-md border border-zinc-300 bg-white px-3 py-2">
                    </div>
                </div>
                <button type="submit"
                    class="mt-4 rounded-md bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700">Hitung
                    stok</button>
            </form>

            <form method="GET" action="{{ route('toko.pesanan') }}"
                class="rounded-lg border border-zinc-200 bg-white p-4">
                <h2 class="font-semibold">Cek Pesanan</h2>
                <label class="mt-3 block text-sm">
                    <span class="text-zinc-600">Nomor pesanan</span>
                    <select name="nomor" required
                        class="mt-1 w-full rounded-md border border-zinc-300 bg-white px-3 py-2">
                        <option value="" disabled @selected(request('nomor') === null)>Pilih pesanan</option>
                        @foreach ($orders as $order)
                            <option value="{{ $order }}" @selected(request('nomor') === $order)>{{ $order }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit"
                    class="mt-4 rounded-md bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700">Periksa
                    pesanan</button>
            </form>
        </section>

        <section id="rekap-stok" class="rounded-lg border border-zinc-200 bg-white">
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 pt-4">
                <div>
                    <h2 class="font-semibold">Rekap Stok Terakhir ({{ $stockSummary->total() }} kombinasi SKU &amp;
                        lokasi)</h2>
                    <p class="mt-0.5 text-xs text-zinc-500">Penjumlahan seluruh ledger aktif (<code
                            class="rounded bg-zinc-100 px-1">SUM(Stok Awal + Mutasi)</code> dengan <code
                            class="rounded bg-zinc-100 px-1">affects_stock=1</code>) sampai data terbaru.</p>
                </div>
                <form method="GET" action="{{ route('toko.index') }}#rekap-stok"
                    class="flex w-full items-center gap-2 sm:w-auto">
                    <input name="q" type="search" value="{{ $search }}"
                        placeholder="Cari SKU, jenis, ukuran, lokasi..."
                        class="w-full rounded-md border border-zinc-300 bg-white px-3 py-1.5 text-sm sm:w-64">
                    <button type="submit"
                        class="rounded-md bg-zinc-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-zinc-700">Cari</button>
                    @if ($search !== '')
                        <a href="{{ route('toko.index') }}#rekap-stok"
                            class="text-xs font-medium text-zinc-600 underline hover:text-zinc-900">Reset</a>
                    @endif
                </form>
            </div>
            @if ($stockSummary->isEmpty())
                <p class="px-4 py-6 text-sm text-zinc-500">
                    {{ $search !== '' ? 'Tidak ada kombinasi SKU & lokasi yang cocok dengan pencarian.' : 'Belum ada data mutasi stok. Unggah file Excel terlebih dahulu.' }}
                </p>
            @else
                <div class="mt-3 overflow-x-auto border-t border-zinc-100">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-zinc-50 text-xs uppercase tracking-wide text-zinc-500">
                            <tr>
                                <th class="px-4 py-2 font-medium">SKU</th>
                                <th class="px-4 py-2 font-medium">Produk</th>
                                <th class="px-4 py-2 font-medium">Lokasi</th>
                                <th class="px-4 py-2 font-medium text-right">Stok Awal</th>
                                <th class="px-4 py-2 font-medium text-right">Mutasi</th>
                                <th class="px-4 py-2 font-medium text-right">Stok Terakhir</th>
                                <th class="px-4 py-2 font-medium">Mutasi Terakhir</th>
                                <th class="px-4 py-2 font-medium">Rincian</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                            @foreach ($stockSummary as $row)
                                @php($openingQty = (int) $row->opening_qty)
                                @php($mutationQty = (int) $row->mutation_qty)
                                @php($availableQty = (int) $row->available_qty)
                                <tr>
                                    <td class="px-4 py-2 font-medium whitespace-nowrap">{{ $row->sku }}</td>
                                    <td class="px-4 py-2">{{ $row->jenis }} ({{ $row->ukuran }})</td>
                                    <td class="px-4 py-2 whitespace-nowrap">{{ $row->location_code }} ·
                                        {{ $row->location_name }}</td>
                                    <td class="px-4 py-2 text-right whitespace-nowrap text-zinc-600">
                                        {{ (int) $row->has_opening > 0 ? $openingQty : '-' }}
                                    </td>
                                    <td
                                        class="px-4 py-2 text-right whitespace-nowrap {{ $mutationQty < 0 ? 'text-red-700' : ($mutationQty > 0 ? 'text-green-700' : 'text-zinc-500') }}">
                                        {{ $mutationQty > 0 ? '+' : '' }}{{ $mutationQty }}
                                    </td>
                                    <td class="px-4 py-2 text-right whitespace-nowrap">
                                        @if ((int) $row->has_opening > 0)
                                            <span
                                                class="font-semibold {{ $availableQty < 0 ? 'text-red-700' : 'text-zinc-900' }}">{{ $availableQty }}
                                                unit</span>
                                        @else
                                            <span class="text-xs font-medium text-amber-700">Tanpa Stok Awal
                                                ({{ $availableQty }})</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2 whitespace-nowrap text-zinc-600">{{ $row->last_event_at ?? '-' }}
                                    </td>
                                    <td class="px-4 py-2 whitespace-nowrap">
                                        <a href="{{ route('toko.stok', ['sku' => $row->sku, 'lokasi' => $row->location_code, 'waktu' => $nowWib]) }}"
                                            class="text-xs font-medium text-zinc-700 underline hover:text-zinc-900">Detail
                                            ledger</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="border-t border-zinc-200 bg-zinc-50 font-semibold text-zinc-900">
                            @php($sumOpening = (int) ($summaryTotals->opening_qty ?? 0))
                            @php($sumMutation = (int) ($summaryTotals->mutation_qty ?? 0))
                            @php($sumAvailable = (int) ($summaryTotals->available_qty ?? 0))
                            <tr>
                                <td colspan="3" class="px-4 py-2">Total keseluruhan ({{ $stockSummary->total() }}
                                    baris)</td>
                                <td class="px-4 py-2 text-right whitespace-nowrap">{{ $sumOpening }}</td>
                                <td
                                    class="px-4 py-2 text-right whitespace-nowrap {{ $sumMutation < 0 ? 'text-red-700' : ($sumMutation > 0 ? 'text-green-700' : 'text-zinc-600') }}">
                                    {{ $sumMutation > 0 ? '+' : '' }}{{ $sumMutation }}</td>
                                <td class="px-4 py-2 text-right whitespace-nowrap">{{ $sumAvailable }} unit</td>
                                <td colspan="2" class="px-4 py-2"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                @if ($stockSummary->hasPages())
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 bg-white px-4 py-3 text-xs text-zinc-600">
                        <div>
                            Menampilkan <span class="font-medium text-zinc-900">{{ $stockSummary->firstItem() }}</span>–<span class="font-medium text-zinc-900">{{ $stockSummary->lastItem() }}</span> dari <span class="font-medium text-zinc-900">{{ $stockSummary->total() }}</span> data
                        </div>
                        <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
                            @if ($stockSummary->onFirstPage())
                                <span class="rounded-md border border-zinc-200 bg-white px-2.5 py-1.5 text-zinc-400">Sebelumnya</span>
                            @else
                                <a href="{{ $stockSummary->previousPageUrl().'#rekap-stok' }}"
                                    class="rounded-md border border-zinc-300 bg-white px-2.5 py-1.5 font-medium text-zinc-700 hover:bg-zinc-50">Sebelumnya</a>
                            @endif

                            @php($current = $stockSummary->currentPage())
                            @php($last = $stockSummary->lastPage())
                            @php($start = max(1, $current - 2))
                            @php($end = min($last, $current + 2))

                            @if ($start > 1)
                                <a href="{{ $stockSummary->url(1).'#rekap-stok' }}"
                                    class="rounded-md border border-zinc-300 bg-white px-2.5 py-1.5 font-medium text-zinc-700 hover:bg-zinc-50">1</a>
                                @if ($start > 2)
                                    <span class="px-1.5 text-zinc-400">...</span>
                                @endif
                            @endif

                            @for ($page = $start; $page <= $end; $page++)
                                @if ($page === $current)
                                    <span class="rounded-md border border-zinc-900 bg-zinc-900 px-2.5 py-1.5 font-medium text-white">{{ $page }}</span>
                                @else
                                    <a href="{{ $stockSummary->url($page).'#rekap-stok' }}"
                                        class="rounded-md border border-zinc-300 bg-white px-2.5 py-1.5 font-medium text-zinc-700 hover:bg-zinc-50">{{ $page }}</a>
                                @endif
                            @endfor

                            @if ($end < $last)
                                @if ($end < $last - 1)
                                    <span class="px-1.5 text-zinc-400">...</span>
                                @endif
                                <a href="{{ $stockSummary->url($last).'#rekap-stok' }}"
                                    class="rounded-md border border-zinc-300 bg-white px-2.5 py-1.5 font-medium text-zinc-700 hover:bg-zinc-50">{{ $last }}</a>
                            @endif

                            @if ($stockSummary->hasMorePages())
                                <a href="{{ $stockSummary->nextPageUrl().'#rekap-stok' }}"
                                    class="rounded-md border border-zinc-300 bg-white px-2.5 py-1.5 font-medium text-zinc-700 hover:bg-zinc-50">Berikutnya</a>
                            @else
                                <span class="rounded-md border border-zinc-200 bg-white px-2.5 py-1.5 text-zinc-400">Berikutnya</span>
                            @endif
                        </nav>
                    </div>
                @endif
            @endif
        </section>
    </div>

    <script>
        document.getElementById('btn-waktu-sekarang')?.addEventListener('click', function() {
            const parts = new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Asia/Jakarta',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hourCycle: 'h23',
            }).formatToParts(new Date()).reduce((acc, part) => {
                acc[part.type] = part.value;
                return acc;
            }, {});

            const input = document.getElementById('input-waktu');
            if (input) {
                input.value =
                    `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}`;
            }
        });
    </script>
@endsection
