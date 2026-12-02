<?php

namespace App\Console\Commands;

use App\Services\TokoLangkahImporter;
use Illuminate\Console\Command;
use Throwable;

class TokoImport extends Command
{
    protected $signature = 'toko:import
        {--dir=data : Folder berisi empat file Excel}
        {--referensi= : Path file Excel referensi eksternal}
        {--gudang= : Path file Excel gudang eksternal}
        {--online= : Path file Excel pesanan online eksternal}
        {--kasir= : Path file Excel kasir eksternal}
        {--fresh : Kosongkan data bisnis lama sebelum mengimpor}';

    protected $description = 'Impor file Excel Toko Langkah dari folder atau path eksternal ke database (idempoten)';

    public function handle(TokoLangkahImporter $importer): int
    {
        $externalFiles = [];
        foreach (['referensi', 'gudang', 'online', 'kasir'] as $type) {
            $option = trim((string) ($this->option($type) ?? ''));
            if ($option === '') {
                continue;
            }

            $filePath = $this->resolvePath($option);
            if (! is_file($filePath)) {
                $this->error("File {$type} tidak ditemukan: {$filePath}");

                return self::FAILURE;
            }

            $externalFiles[$type] = [
                'path' => $filePath,
                'name' => basename($filePath),
            ];
        }

        $fresh = (bool) $this->option('fresh');

        if ($externalFiles !== []) {
            try {
                $importer->importFiles($externalFiles, 'cli-external', $fresh);
            } catch (Throwable $e) {
                $this->error('Impor gagal: '.$e->getMessage());

                return self::FAILURE;
            }

            $this->info('Import Toko Langkah selesai.');
            $this->line('Sumber: file eksternal ('.count($externalFiles).' file)');

            return $this->renderResult($importer);
        }

        $dirPath = $this->resolvePath((string) $this->option('dir'));

        if (! is_dir($dirPath)) {
            $this->error("Folder tidak ditemukan: {$dirPath}");

            return self::FAILURE;
        }

        try {
            $importer->import($dirPath, $fresh);
        } catch (Throwable $e) {
            $this->error('Impor gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Import Toko Langkah selesai.');
        $this->line('Folder: '.$dirPath);

        return $this->renderResult($importer);
    }

    private function resolvePath(string $path): string
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1
            ? $path
            : base_path($path);
    }

    private function renderResult(TokoLangkahImporter $importer): int
    {
        $this->newLine();

        $this->table(
            ['File', 'Sheet', 'Baris'],
            $this->sheetSummary($importer),
        );

        $this->newLine();
        $this->line('Baris baru disimpan : '.$importer->inserted);
        $this->line('Baris diperbarui    : '.$importer->updated);
        $this->line('Baris sama dilewati : '.$importer->skipped);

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
