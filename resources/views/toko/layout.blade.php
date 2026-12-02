<!DOCTYPE html>
<html lang="id">

<head>
    @include('partials.head', ['title' => 'Toko Langkah'])
</head>

<body class="min-h-screen bg-zinc-100 text-zinc-900">
    <header class="border-b border-zinc-500 bg-white">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-4">
            <a href="{{ route('toko.index') }}" class="text-lg font-semibold">Toko Langkah</a>
            <nav class="flex flex-wrap items-center gap-4 text-sm text-zinc-600">
                <a href="{{ route('toko.index') }}"
                    class="{{ request()->routeIs('toko.index') ? 'font-semibold text-zinc-900' : 'hover:text-zinc-900' }}">Ringkasan</a>
                <a href="{{ route('toko.stok') }}"
                    class="{{ request()->routeIs('toko.stok') ? 'font-semibold text-zinc-900' : 'hover:text-zinc-900' }}">Cek
                    Stok</a>
                <a href="{{ route('toko.pesanan') }}"
                    class="{{ request()->routeIs('toko.pesanan') ? 'font-semibold text-zinc-900' : 'hover:text-zinc-900' }}">Cek
                    Pesanan</a>
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-8">
        @yield('content')
    </main>
</body>

</html>
