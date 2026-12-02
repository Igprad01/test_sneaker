<?php

namespace App\Http\Controllers;

use App\Services\OrderChecker;
use App\Services\StockChecker;
use App\Services\TokoLangkahImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class TokoController extends Controller
{
    public function index(): View
    {
        return view('toko.index', [
            'counts' => [
                'items' => DB::table('items')->count(),
                'locations' => DB::table('locations')->count(),
                'orders' => DB::table('orders')->count(),
                'stock_movements' => DB::table('stock_movements')->count(),
            ],
            'lastRun' => DB::table('import_runs')->latest('id')->first(),
            'items' => DB::table('items')->orderBy('sku')->get(['sku', 'jenis', 'ukuran']),
            'locations' => DB::table('locations')->orderBy('code')->get(['code', 'name']),
            'orders' => DB::table('orders')->orderBy('order_no')->pluck('order_no'),
        ]);
    }

    public function import(TokoLangkahImporter $importer): RedirectResponse
    {
        try {
            $importer->import(base_path('data'));
        } catch (Throwable $e) {
            return redirect()->route('toko.index')->with('error', 'Impor gagal: '.$e->getMessage());
        }

        return redirect()->route('toko.index')->with('import', [
            'inserted' => $importer->inserted,
            'skipped' => $importer->skipped,
            'warnings' => $importer->warnings,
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
