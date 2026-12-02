<?php

namespace App\Http\Controllers;

use App\Services\OrderChecker;
use App\Services\StockChecker;
use App\Services\TokoLangkahImporter;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class TokoController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $latestEventAt = DB::table('stock_movements')
            ->where('affects_stock', 1)
            ->where('status', 'active')
            ->max('event_at');

        $defaultWaktu = $latestEventAt !== null
            ? Carbon::parse((string) $latestEventAt)->format('Y-m-d\TH:i:s')
            : now()->format('Y-m-d\TH:i:s');

        $nowWib = now()->format('Y-m-d H:i:s');
        $detailWaktu = $latestEventAt !== null && (string) $latestEventAt > $nowWib
            ? (string) $latestEventAt
            : $nowWib;

        $baseQuery = DB::table('stock_movements')
            ->join('items', 'items.id', '=', 'stock_movements.item_id')
            ->join('locations', 'locations.id', '=', 'stock_movements.location_id')
            ->where('stock_movements.affects_stock', 1)
            ->where('stock_movements.status', 'active');

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $baseQuery->where(function ($query) use ($like): void {
                $query->where('items.sku', 'like', $like)
                    ->orWhere('items.jenis', 'like', $like)
                    ->orWhere('items.ukuran', 'like', $like)
                    ->orWhere('locations.code', 'like', $like)
                    ->orWhere('locations.name', 'like', $like);
            });
        }

        $summaryTotals = (clone $baseQuery)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN stock_movements.movement_type = 'stock_awal' THEN stock_movements.quantity ELSE 0 END), 0) as opening_qty,
                COALESCE(SUM(CASE WHEN stock_movements.movement_type != 'stock_awal' THEN stock_movements.quantity ELSE 0 END), 0) as mutation_qty,
                COALESCE(SUM(stock_movements.quantity), 0) as available_qty
            ")
            ->first();

        $stockSummary = (clone $baseQuery)
            ->groupBy('items.id', 'items.sku', 'items.jenis', 'items.ukuran', 'locations.id', 'locations.code', 'locations.name')
            ->orderBy('items.sku')
            ->orderBy('locations.code')
            ->select([
                'items.sku',
                'items.jenis',
                'items.ukuran',
                'locations.code as location_code',
                'locations.name as location_name',
                DB::raw("SUM(CASE WHEN stock_movements.movement_type = 'stock_awal' THEN stock_movements.quantity ELSE 0 END) as opening_qty"),
                DB::raw("SUM(CASE WHEN stock_movements.movement_type != 'stock_awal' THEN stock_movements.quantity ELSE 0 END) as mutation_qty"),
                DB::raw('SUM(stock_movements.quantity) as available_qty'),
                DB::raw("SUM(CASE WHEN stock_movements.movement_type = 'stock_awal' THEN 1 ELSE 0 END) as has_opening"),
                DB::raw('MAX(stock_movements.event_at) as last_event_at'),
            ])
            ->paginate(10)
            ->withQueryString();

        return view('toko.index', [
            'counts' => [
                'items' => DB::table('items')->count(),
                'locations' => DB::table('locations')->count(),
                'orders' => DB::table('orders')->count(),
                'stock_movements' => DB::table('stock_movements')->count(),
                'total_stock' => (int) DB::table('stock_movements')
                    ->where('affects_stock', 1)
                    ->where('status', 'active')
                    ->sum('quantity'),
            ],
            'search' => $search,
            'defaultWaktu' => $defaultWaktu,
            'nowWib' => $detailWaktu,
            'stockSummary' => $stockSummary,
            'summaryTotals' => $summaryTotals,
            'lastRun' => DB::table('import_runs')->latest('id')->first(),
            'items' => DB::table('items')->orderBy('sku')->get(['sku', 'jenis', 'ukuran']),
            'locations' => DB::table('locations')->orderBy('code')->get(['code', 'name']),
            'orders' => DB::table('orders')->orderBy('order_no')->pluck('order_no'),
        ]);
    }

    public function import(Request $request, TokoLangkahImporter $importer): RedirectResponse
    {
        $request->validate([
            'referensi' => ['nullable', 'file', 'extensions:xlsx,xls', 'max:20480'],
            'gudang' => ['nullable', 'file', 'extensions:xlsx,xls', 'max:20480'],
            'online' => ['nullable', 'file', 'extensions:xlsx,xls', 'max:20480'],
            'kasir' => ['nullable', 'file', 'extensions:xlsx,xls', 'max:20480'],
        ], [
            '*.file' => 'File yang diunggah tidak valid.',
            '*.extensions' => 'File harus berformat .xlsx atau .xls.',
            '*.max' => 'Ukuran file maksimal 20 MB.',
        ]);

        /** @var array<string, array{path: string, name?: string}> $files */
        $files = [];
        foreach (['referensi', 'gudang', 'online', 'kasir'] as $type) {
            $uploaded = $request->file($type);
            if ($uploaded === null) {
                continue;
            }

            $realPath = $uploaded->getRealPath();
            if ($realPath !== false) {
                $files[$type] = [
                    'path' => $realPath,
                    'name' => $uploaded->getClientOriginalName(),
                ];
            }
        }

        if ($files === []) {
            return redirect()->route('toko.index')
                ->withErrors(['import_files' => 'Pilih minimal satu file Excel eksternal untuk diimpor.']);
        }

        if (! isset($files['referensi']) && DB::table('items')->count() === 0) {
            return redirect()->route('toko.index')
                ->withErrors(['import_files' => 'Master produk/lokasi masih kosong. Unggah file Referensi terlebih dahulu atau bersamaan dengan file lainnya.']);
        }

        try {
            $importer->importFiles($files, 'upload-manual');
        } catch (Throwable $e) {
            return redirect()->route('toko.index')->with('error', 'Impor gagal: '.$e->getMessage());
        }

        return redirect()->route('toko.index')->with('import', [
            'inserted' => $importer->inserted,
            'updated' => $importer->updated,
            'skipped' => $importer->skipped,
            'warnings' => $importer->warnings,
            'processed' => $importer->processed,
        ]);
    }

    public function stok(Request $request, StockChecker $checker): View
    {
        $input = $request->only(['sku', 'lokasi', 'waktu']);
        $result = null;

        if ($request->filled(['sku', 'lokasi', 'waktu'])) {
            $request->validate([
                'sku' => ['required', 'string'],
                'lokasi' => ['required', 'string'],
                'waktu' => ['required', 'string'],
            ]);

            $waktu = str_replace('T', ' ', (string) $input['waktu']);
            if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $waktu) === 1) {
                $waktu .= ':00';
            }

            $result = $checker->check((string) $input['sku'], (string) $input['lokasi'], $waktu);
        }

        return view('toko.stok', [
            'input' => $input,
            'result' => $result,
        ]);
    }

    public function pesanan(Request $request, OrderChecker $checker): View
    {
        $nomor = (string) $request->query('nomor', '');

        return view('toko.pesanan', [
            'nomor' => $nomor,
            'result' => $nomor !== '' ? $checker->check($nomor) : null,
        ]);
    }
}
