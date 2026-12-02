@extends('toko.layout')

@section('breadcrumb', 'Dashboard')

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-xl font-semibold text-slate-800">Dashboard Rekonsiliasi Stok &amp; Pesanan</h1>
        </div>

        @if (session('import'))
            @php($summary = session('import'))
            <div class="rounded border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                <p class="font-semibold">Impor selesai: {{ $summary['inserted'] }} baris baru, {{ $summary['updated'] ?? 0 }}
                    baris diperbarui, {{ $summary['skipped'] }} baris sama dilewati.</p>
                @if (!empty($summary['processed']))
                    <ul class="mt-2 list-disc space-y-0.5 pl-5 text-xs text-emerald-800">
                        @foreach ($summary['processed'] as $entry)
                            <li>{{ $entry['file'] }} / {{ $entry['sheet'] }}: {{ $entry['rows'] }} baris</li>
                        @endforeach
                    </ul>
                @endif
                @if (count($summary['warnings']) > 0)
                    <ul class="mt-2 list-disc space-y-0.5 pl-5 text-xs text-amber-800">
                        @foreach ($summary['warnings'] as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        @if (session('error'))
            <div class="rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">{{ session('error') }}</div>
        @endif

        @if ($errors->any())
            <div class="rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            @foreach ([
                ['label' => 'Item', 'value' => $counts['items'], 'bar' => 'border-t-sky-500'],
                ['label' => 'Lokasi', 'value' => $counts['locations'], 'bar' => 'border-t-teal-500'],
                ['label' => 'Pesanan', 'value' => $counts['orders'], 'bar' => 'border-t-amber-500'],
                ['label' => 'Mutasi Stok', 'value' => $counts['stock_movements'], 'bar' => 'border-t-slate-500'],
                ['label' => 'Total Stok Aktif', 'value' => $counts['total_stock'], 'bar' => 'border-t-blue-600'],
            ] as $stat)
                <div class="rounded border border-slate-200 border-t-4 {{ $stat['bar'] }} bg-white p-4 shadow-xs">
                    <div class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $stat['label'] }}</div>
                    <div class="mt-1 text-2xl font-bold text-slate-800">{{ number_format($stat['value'], 0, ',', '.') }}</div>
                </div>
            @endforeach
        </section>

        <section id="impor-excel" class="rounded border border-slate-200 bg-white shadow-xs">
            <div class="border-b border-slate-200 bg-slate-50 px-4 py-2.5">
                <h2 class="text-sm font-semibold text-slate-800">Impor Manual (File Excel Eksternal)</h2>
            </div>
            <div class="p-4">
                <p class="text-sm text-slate-600">Pilih file Excel eksternal dari komputer Anda (<code class="rounded bg-slate-100 px-1 text-xs">.xlsx</code>). Baris baru ditambahkan dan baris yang berubah diperbarui otomatis.</p>
                <form method="POST" action="{{ route('toko.import') }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="block text-sm">
                            <span class="font-medium text-slate-700">1. Referensi</span>
                            <span class="block text-xs text-slate-500">Sheet: Lokasi, Produk, Stok Awal</span>
                            <input type="file" name="referensi" accept=".xlsx,.xls"
                                class="mt-1 block w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700 file:mr-3 file:rounded file:border-0 file:bg-slate-100 file:px-2.5 file:py-1 file:text-xs file:font-medium file:text-slate-700 hover:file:bg-slate-200">
                        </label>
                        <label class="block text-sm">
                            <span class="font-medium text-slate-700">2. Gudang</span>
                            <span class="block text-xs text-slate-500">Sheet: Saldo BIN, Aktivitas, Hitung Fisik</span>
                            <input type="file" name="gudang" accept=".xlsx,.xls"
                                class="mt-1 block w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700 file:mr-3 file:rounded file:border-0 file:bg-slate-100 file:px-2.5 file:py-1 file:text-xs file:font-medium file:text-slate-700 hover:file:bg-slate-200">
                        </label>
                        <label class="block text-sm">
                            <span class="font-medium text-slate-700">3. Pesanan Online</span>
                            <span class="block text-xs text-slate-500">Sheet: Pesanan Online, Item Online, Proses Online, Retur Online</span>
                            <input type="file" name="online" accept=".xlsx,.xls"
                                class="mt-1 block w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700 file:mr-3 file:rounded file:border-0 file:bg-slate-100 file:px-2.5 file:py-1 file:text-xs file:font-medium file:text-slate-700 hover:file:bg-slate-200">
                        </label>
                        <label class="block text-sm">
                            <span class="font-medium text-slate-700">4. Kasir</span>
                            <span class="block text-xs text-slate-500">Sheet: Penjualan Kasir, Item Kasir</span>
                            <input type="file" name="kasir" accept=".xlsx,.xls"
                                class="mt-1 block w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-700 file:mr-3 file:rounded file:border-0 file:bg-slate-100 file:px-2.5 file:py-1 file:text-xs file:font-medium file:text-slate-700 hover:file:bg-slate-200">
                        </label>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
                        <button type="submit"
                            class="rounded bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Unggah &amp; Impor</button>
                        @if ($lastRun)
                            <p class="text-xs text-slate-500">Impor terakhir ({{ $lastRun->source_dir }}) {{ $lastRun->finished_at }}:
                                {{ $lastRun->rows_inserted }} baru, {{ $lastRun->rows_updated ?? 0 }} diperbarui, {{ $lastRun->rows_skipped }} sama dilewati.
                            </p>
                        @endif
                    </div>
                </form>
            </div>
        </section>

        <section class="grid gap-4 lg:grid-cols-2">
            <form method="GET" action="{{ route('toko.stok') }}" class="rounded border border-slate-200 bg-white shadow-xs">
                <div class="border-b border-slate-200 bg-slate-50 px-4 py-2.5">
                    <h2 class="text-sm font-semibold text-slate-800">Cek Stok</h2>
                </div>
                <div class="space-y-3 p-4">
                    <label class="block text-sm">
                        <span class="font-medium text-slate-700">SKU</span>
                        <select name="sku" required
                            class="mt-1 w-full rounded border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none">
                            @if ($items->isEmpty())
                                <option value="" disabled selected>Belum ada data SKU</option>
                            @endif
                            @foreach ($items as $item)
                                <option value="{{ $item->sku }}" @selected(request('sku') === $item->sku)>{{ $item->sku }} - {{ $item->jenis }} ({{ $item->ukuran }})</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm">
                        <span class="font-medium text-slate-700">Lokasi</span>
                        <select name="lokasi" required
                            class="mt-1 w-full rounded border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none">
                            @if ($locations->isEmpty())
                                <option value="" disabled selected>Belum ada data lokasi</option>
                            @endif
                            @foreach ($locations as $location)
                                <option value="{{ $location->code }}" @selected(request('lokasi') === $location->code)>{{ $location->code }} - {{ $location->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="block text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <label for="input-waktu" class="font-medium text-slate-700">Waktu (WIB)</label>
                            <button type="button" id="btn-waktu-sekarang"
                                class="text-xs font-medium text-blue-600 hover:underline">Gunakan waktu sekarang</button>
                        </div>
                        @php($waktuValue = str_replace(' ', 'T', (string) request('waktu', $defaultWaktu)))
                        <input id="input-waktu" type="datetime-local" step="1" name="waktu" required
                            value="{{ $waktuValue }}"
                            class="mt-1 w-full rounded border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none">
                    </div>
                </div>
                <div class="border-t border-slate-100 bg-slate-50/60 px-4 py-3">
                    <button type="submit"
                        class="rounded bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Hitung Stok</button>
                </div>
            </form>

            <form method="GET" action="{{ route('toko.pesanan') }}"
                class="flex flex-col justify-between rounded border border-slate-200 bg-white shadow-xs">
                <div>
                    <div class="border-b border-slate-200 bg-slate-50 px-4 py-2.5">
                        <h2 class="text-sm font-semibold text-slate-800">Cek Pesanan</h2>
                    </div>
                    <div class="p-4">
                        <label class="block text-sm">
                            <span class="font-medium text-slate-700">Nomor pesanan</span>
                            <select name="nomor" required
                                class="mt-1 w-full rounded border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 focus:border-blue-500 focus:outline-none">
                                <option value="" disabled @selected(request('nomor') === null)>Pilih pesanan</option>
                                @foreach ($orders as $order)
                                    <option value="{{ $order }}" @selected(request('nomor') === $order)>{{ $order }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                </div>
                <div class="border-t border-slate-100 bg-slate-50/60 px-4 py-3">
                    <button type="submit"
                        class="rounded bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Periksa Pesanan</button>
                </div>
            </form>
        </section>

        <section id="rekap-stok" class="rounded border border-slate-200 bg-white shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-slate-800">Rekap Stok Terakhir ({{ $stockSummary->total() }} kombinasi SKU &amp; lokasi)</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Total <code class="rounded bg-white px-1 border border-slate-200">Stok Awal + Mutasi</code> aktif (<code class="rounded bg-white px-1 border border-slate-200">affects_stock=1</code>).</p>
                </div>
                <form method="GET" action="{{ route('toko.index') }}#rekap-stok"
                    class="flex w-full items-center gap-2 sm:w-auto">
                    <input name="q" type="search" value="{{ $search }}"
                        placeholder="Cari SKU, jenis, ukuran, lokasi..."
                        class="w-full rounded border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-800 focus:border-blue-500 focus:outline-none sm:w-64">
                    <button type="submit"
                        class="rounded bg-blue-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-blue-700">Cari</button>
                    @if ($search !== '')
                        <a href="{{ route('toko.index') }}#rekap-stok"
                            class="text-xs font-medium text-slate-600 underline hover:text-slate-900">Reset</a>
                    @endif
                </form>
            </div>
            @if ($stockSummary->isEmpty())
                <p class="px-4 py-6 text-center text-sm text-slate-500">
                    {{ $search !== '' ? 'Tidak ada kombinasi SKU & lokasi yang cocok dengan pencarian.' : 'Belum ada data mutasi stok. Unggah file Excel terlebih dahulu.' }}
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-600">
                            <tr>
                                <th class="px-4 py-2.5 font-semibold">SKU</th>
                                <th class="px-4 py-2.5 font-semibold">Produk</th>
                                <th class="px-4 py-2.5 font-semibold">Lokasi</th>
                                <th class="px-4 py-2.5 font-semibold text-right">Stok Awal</th>
                                <th class="px-4 py-2.5 font-semibold text-right">Mutasi</th>
                                <th class="px-4 py-2.5 font-semibold text-right">Stok Terakhir</th>
                                <th class="px-4 py-2.5 font-semibold">Mutasi Terakhir</th>
                                <th class="px-4 py-2.5 font-semibold">Rincian</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach ($stockSummary as $row)
                                @php($openingQty = (int) $row->opening_qty)
                                @php($mutationQty = (int) $row->mutation_qty)
                                @php($availableQty = (int) $row->available_qty)
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-2 font-medium text-slate-800 whitespace-nowrap">{{ $row->sku }}</td>
                                    <td class="px-4 py-2 text-slate-700">{{ $row->jenis }} ({{ $row->ukuran }})</td>
                                    <td class="px-4 py-2 text-slate-600 whitespace-nowrap">{{ $row->location_code }} · {{ $row->location_name }}</td>
                                    <td class="px-4 py-2 text-right whitespace-nowrap text-slate-600">
                                        {{ (int) $row->has_opening > 0 ? $openingQty : '-' }}
                                    </td>
                                    <td class="px-4 py-2 text-right whitespace-nowrap {{ $mutationQty < 0 ? 'text-red-600' : ($mutationQty > 0 ? 'text-emerald-600' : 'text-slate-500') }}">
                                        {{ $mutationQty > 0 ? '+' : '' }}{{ $mutationQty }}
                                    </td>
                                    <td class="px-4 py-2 text-right whitespace-nowrap font-semibold">
                                        @if ((int) $row->has_opening > 0)
                                            <span class="{{ $availableQty < 0 ? 'text-red-600' : 'text-slate-900' }}">{{ $availableQty }} unit</span>
                                        @else
                                            <span class="text-xs font-medium text-amber-700">Tanpa Stok Awal ({{ $availableQty }})</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2 whitespace-nowrap text-slate-500">{{ $row->last_event_at ?? '-' }}</td>
                                    <td class="px-4 py-2 whitespace-nowrap">
                                        <a href="{{ route('toko.stok', ['sku' => $row->sku, 'lokasi' => $row->location_code, 'waktu' => $nowWib]) }}"
                                            class="text-xs font-medium text-blue-600 hover:underline">Detail ledger</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="border-t border-slate-200 bg-slate-50 font-semibold text-slate-800">
                            @php($sumOpening = (int) ($summaryTotals->opening_qty ?? 0))
                            @php($sumMutation = (int) ($summaryTotals->mutation_qty ?? 0))
                            @php($sumAvailable = (int) ($summaryTotals->available_qty ?? 0))
                            <tr>
                                <td colspan="3" class="px-4 py-2.5">Total keseluruhan ({{ $stockSummary->total() }} baris)</td>
                                <td class="px-4 py-2.5 text-right whitespace-nowrap">{{ $sumOpening }}</td>
                                <td class="px-4 py-2.5 text-right whitespace-nowrap {{ $sumMutation < 0 ? 'text-red-600' : ($sumMutation > 0 ? 'text-emerald-600' : 'text-slate-600') }}">
                                    {{ $sumMutation > 0 ? '+' : '' }}{{ $sumMutation }}</td>
                                <td class="px-4 py-2.5 text-right whitespace-nowrap">{{ $sumAvailable }} unit</td>
                                <td colspan="2" class="px-4 py-2.5"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                @if ($stockSummary->hasPages())
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-white px-4 py-3 text-xs text-slate-600">
                        <div>
                            Menampilkan <span class="font-medium text-slate-900">{{ $stockSummary->firstItem() }}</span>–<span class="font-medium text-slate-900">{{ $stockSummary->lastItem() }}</span> dari <span class="font-medium text-slate-900">{{ $stockSummary->total() }}</span> data
                        </div>
                        <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
                            @if ($stockSummary->onFirstPage())
                                <span class="rounded border border-slate-200 bg-white px-2.5 py-1.5 text-slate-400">Sebelumnya</span>
                            @else
                                <a href="{{ $stockSummary->previousPageUrl().'#rekap-stok' }}"
                                    class="rounded border border-slate-300 bg-white px-2.5 py-1.5 font-medium text-slate-700 hover:bg-slate-50">Sebelumnya</a>
                            @endif

                            @php($current = $stockSummary->currentPage())
                            @php($last = $stockSummary->lastPage())
                            @php($start = max(1, $current - 2))
                            @php($end = min($last, $current + 2))

                            @if ($start > 1)
                                <a href="{{ $stockSummary->url(1).'#rekap-stok' }}"
                                    class="rounded border border-slate-300 bg-white px-2.5 py-1.5 font-medium text-slate-700 hover:bg-slate-50">1</a>
                                @if ($start > 2)
                                    <span class="px-1.5 text-slate-400">...</span>
                                @endif
                            @endif

                            @for ($page = $start; $page <= $end; $page++)
                                @if ($page === $current)
                                    <span class="rounded border border-blue-600 bg-blue-600 px-2.5 py-1.5 font-medium text-white">{{ $page }}</span>
                                @else
                                    <a href="{{ $stockSummary->url($page).'#rekap-stok' }}"
                                        class="rounded border border-slate-300 bg-white px-2.5 py-1.5 font-medium text-slate-700 hover:bg-slate-50">{{ $page }}</a>
                                @endif
                            @endfor

                            @if ($end < $last)
                                @if ($end < $last - 1)
                                    <span class="px-1.5 text-slate-400">...</span>
                                @endif
                                <a href="{{ $stockSummary->url($last).'#rekap-stok' }}"
                                    class="rounded border border-slate-300 bg-white px-2.5 py-1.5 font-medium text-slate-700 hover:bg-slate-50">{{ $last }}</a>
                            @endif

                            @if ($stockSummary->hasMorePages())
                                <a href="{{ $stockSummary->nextPageUrl().'#rekap-stok' }}"
                                    class="rounded border border-slate-300 bg-white px-2.5 py-1.5 font-medium text-slate-700 hover:bg-slate-50">Berikutnya</a>
                            @else
                                <span class="rounded border border-slate-200 bg-white px-2.5 py-1.5 text-slate-400">Berikutnya</span>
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
