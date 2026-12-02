@extends('toko.layout')

@section('content')
    <div class="space-y-6">
        @if (session('import'))
            @php($summary = session('import'))
            <div class="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-900">
                <p class="font-medium">Impor selesai: {{ $summary['inserted'] }} baris baru, {{ $summary['skipped'] }} baris
                    duplikat dilewati.</p>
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

        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([['label' => 'Item', 'value' => $counts['items']], ['label' => 'Lokasi', 'value' => $counts['locations']], ['label' => 'Pesanan', 'value' => $counts['orders']], ['label' => 'Mutasi stok', 'value' => $counts['stock_movements']]] as $stat)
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
                    {{ $lastRun->finished_at }}: {{ $lastRun->rows_inserted }} baris baru, {{ $lastRun->rows_skipped }}
                    duplikat dilewati.</p>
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
                            @foreach ($locations as $location)
                                <option value="{{ $location->code }}" @selected(request('lokasi') === $location->code)>{{ $location->code }} -
                                    {{ $location->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm">
                        <span class="text-zinc-600">Waktu (WIB)</span>
                        @php($waktuValue = str_replace(' ', 'T', (string) request('waktu', '2026-11-06T00:00:00')))
                        <input type="datetime-local" step="1" name="waktu" required value="{{ $waktuValue }}"
                            class="mt-1 w-full rounded-md border border-zinc-300 bg-white px-3 py-2">
                    </label>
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
    </div>
@endsection
