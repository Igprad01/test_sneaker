<!DOCTYPE html>
<html lang="id">

<head>
    @include('partials.head', ['title' => 'Toko Langkah'])
</head>

<body class="min-h-screen bg-slate-100 text-slate-900">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-4">
            <a href="{{ route('toko.index') }}" class="text-lg font-semibold text-slate-900">Toko Langkah</a>
            <nav class="flex flex-wrap items-center gap-4 text-sm text-slate-600">
                <a href="{{ route('toko.index') }}"
                    class="{{ request()->routeIs('toko.index') ? 'font-semibold text-blue-600' : 'hover:text-slate-900' }}">Ringkasan</a>
                <a href="{{ route('toko.stok') }}"
                    class="{{ request()->routeIs('toko.stok') ? 'font-semibold text-blue-600' : 'hover:text-slate-900' }}">Cek Stok</a>
                <a href="{{ route('toko.pesanan') }}"
                    class="{{ request()->routeIs('toko.pesanan') ? 'font-semibold text-blue-600' : 'hover:text-slate-900' }}">Cek Pesanan</a>
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-8">
        @yield('content')
    </main>
</body>

</html>
