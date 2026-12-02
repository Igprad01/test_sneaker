<?php

namespace App\Console\Commands;

use App\Services\TokoLangkahImporter;
use Illuminate\Console\Command;
use Throwable;

class TokoImport extends Command
{
    protected $signature = 'toko:import {--dir=data : Folder berisi empat file Excel}';

    protected $description = 'Impor empat file Excel Toko Langkah ke database (idempoten)';

    public function handle(TokoLangkahImporter $importer): int
    {
        $dir = (string) $this->option('dir');
        $dirPath = str_starts_with($dir, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $dir)
            ? $dir
            : base_path($dir);

        if (! is_dir($dirPath)) {
            $this->error("Folder tidak ditemukan: {$dirPath}");

            return self::FAILURE;
        }

        try {
            $importer->import($dirPath);
        } catch (Throwable $e) {
            $this->error('Impor gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Import Toko Langkah selesai.');
        $this->line('Folder: '.$dirPath);
        $this->newLine();

        $this->table(
            ['File', 'Sheet', 'Baris'],
            $this->sheetSummary($importer),
        );

        $this->newLine();
        $this->line('Baris baru disimpan : '.$importer->inserted);
        $this->line('Baris duplikat dilewati : '.$importer->skipped);

        if ($importer->warnings !== []) {
            $this->newLine();
            $this->warn('Peringatan:');
            foreach ($importer->warnings as $warning) {
                $this->line(' - '.$warning);
            }
        }

        return self::SUCCESS;
    }

    /**
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private function sheetSummary(TokoLangkahImporter $importer): array
    {
        $rows = [];
        foreach ($importer->processed as $entry) {
            $rows[] = [$entry['file'], $entry['sheet'], $entry['rows']];
        }

        return $rows;
    }
}
