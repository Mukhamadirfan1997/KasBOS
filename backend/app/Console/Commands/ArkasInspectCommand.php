<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\Arkas\ArkasClient;
use App\Services\Security\SecretStore;
use Throwable;

class ArkasInspectCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'arkas:inspect 
                            {--table=kas_umum : Nama tabel yang ingin diinspeksi secara spesifik}
                            {--limit=5 : Jumlah baris sampel yang ingin ditampilkan}
                            {--password= : Passphrase ARKAS (opsional, jika tidak ada di .env)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Inspeksi koneksi READ-ONLY ke database ARKAS (SQLCipher/SQLite3MC)';

    /**
     * Execute the console command.
     */
    public function handle(ArkasClient $client, SecretStore $secrets): int
    {
        $this->info('====================================================');
        $this->info('        ARKAS COMPANION — DATABASE INSPECTOR        ');
        $this->info('====================================================');

        $dbPath = config('arkas.path');
        $this->line("<comment>Lokasi Database ARKAS :</comment> {$dbPath}");

        if (!file_exists($dbPath)) {
            $this->error("File database ARKAS tidak ditemukan pada lokasi: {$dbPath}");
            return Command::FAILURE;
        }

        try {
            $versions = $client->getEngineVersions();
            $this->line("<comment>SQLite Engine Version :</comment> {$versions['sqlite_version']}");
            $this->line("<comment>Cipher Engine Version :</comment> {$versions['sqlite3mc_version']}");
        } catch (Throwable $e) {
            $this->error('Gagal membaca informasi engine: ' . $e->getMessage());
            return Command::FAILURE;
        }

        $password = (string) $this->option('password');

        if ($password === '') {
            try {
                $password = $secrets->getArkasPassword();
            } catch (Throwable) {
                $password = '';
            }
        }

        if ($password === '') {
            $this->newLine();
            $this->warn('Passphrase belum tersimpan. Jalankan "php artisan arkas:password:set" agar tersimpan terenkripsi.');
            $password = (string) $this->secret('Silakan masukkan passphrase database ARKAS:');

            if ($password !== '') {
                $secrets->setArkasPassword($password);
                $this->info('Passphrase berhasil disimpan terenkripsi di app_settings.');
            }
        }

        if (empty($password)) {
            $this->error('Passphrase wajib diisi untuk membuka database terenkripsi ARKAS.');
            return Command::FAILURE;
        }

        $this->newLine();
        $this->info('Menghubungkan ke database ARKAS dalam mode READ-ONLY...');

        try {
            $client->connect($password);
            $this->info('✓ Berhasil terhubung dan terotentikasi dengan SQLCipher/SQLite3MC!');
        } catch (Throwable $e) {
            $this->error('✗ Gagal membuka database ARKAS: ' . $e->getMessage());
            return Command::FAILURE;
        }

        $this->newLine();
        $this->line('<comment>--- 1. VERIFIKASI KEAMANAN READ-ONLY ---</comment>');
        try {
            $roStatus = $client->verifyReadOnly();
            $this->info("✓ Proteksi READ-ONLY Aktif: {$roStatus['status']}");
            $this->line("  Error Code Engine : {$roStatus['error_code']} (SQLITE_READONLY)");
            $this->line("  Pesan SQLite      : \"{$roStatus['engine_message']}\" (Operasi write diblokir)");
        } catch (Throwable $e) {
            $this->error('✗ Uji READ-ONLY gagal: ' . $e->getMessage());
            return Command::FAILURE;
        }

        $this->newLine();
        $this->line('<comment>--- 2. DAFTAR TABEL DATABASE ARKAS ---</comment>');
        try {
            $tables = $client->getTables();
            $tableCount = count($tables);
            $this->info("Ditemukan total {$tableCount} tabel dalam database ARKAS:");

            $tableRows = [];
            foreach (array_chunk($tables, 3) as $chunk) {
                $tableRows[] = array_pad($chunk, 3, '');
            }
            $this->table(['Kolom 1', 'Kolom 2', 'Kolom 3'], $tableRows);
        } catch (Throwable $e) {
            $this->error('Gagal membaca daftar tabel: ' . $e->getMessage());
            return Command::FAILURE;
        }

        $targetTable = (string) $this->option('table');
        $this->newLine();
        $this->line("<comment>--- 3. STRUKTUR TABEL: [{$targetTable}] ---</comment>");

        if (!in_array($targetTable, $tables, true)) {
            $this->warn("Tabel [{$targetTable}] tidak ditemukan di dalam database ARKAS.");
            return Command::SUCCESS;
        }

        try {
            $columns = $client->getTableColumns($targetTable);
            $colRows = array_map(function ($col) {
                return [
                    'CID' => $col['cid'] ?? '-',
                    'Nama Kolom' => $col['name'] ?? '-',
                    'Tipe Data' => $col['type'] ?? '-',
                    'Not Null' => !empty($col['notnull']) ? 'YES' : 'NO',
                    'Default Value' => $col['dflt_value'] ?? 'NULL',
                    'Primary Key' => !empty($col['pk']) ? 'YES' : 'NO',
                ];
            }, $columns);

            $this->table(['CID', 'Nama Kolom', 'Tipe Data', 'Not Null', 'Default Value', 'Primary Key'], $colRows);
        } catch (Throwable $e) {
            $this->error("Gagal membaca struktur tabel [{$targetTable}]: " . $e->getMessage());
            return Command::FAILURE;
        }

        $this->newLine();
        $this->line("<comment>--- 4. DATA SAMPLE: [{$targetTable}] ---</comment>");
        try {
            $totalRows = $client->getRowCount($targetTable);
            $this->info("Total record pada tabel [{$targetTable}]: {$totalRows} baris.");

            $limit = (int) $this->option('limit');
            $samples = $client->getSampleRecords($targetTable, $limit);

            if (empty($samples)) {
                $this->line("Tabel [{$targetTable}] kosong (0 baris data).");
            } else {
                $headers = array_keys($samples[0]);
                // Batasi lebar kolom jika terlalu banyak agar rapi di terminal
                $displayHeaders = array_slice($headers, 0, 10);
                $displayRows = array_map(function ($row) use ($displayHeaders) {
                    $sliced = [];
                    foreach ($displayHeaders as $h) {
                        $val = $row[$h] ?? null;
                        if (is_null($val)) {
                            $sliced[] = '<null>';
                        } elseif (is_string($val) && strlen($val) > 30) {
                            $sliced[] = substr($val, 0, 27) . '...';
                        } else {
                            $sliced[] = (string) $val;
                        }
                    }
                    return $sliced;
                }, $samples);

                $this->info("Menampilkan {$limit} baris pertama (maksimal 10 kolom pertama):");
                $this->table($displayHeaders, $displayRows);
            }
        } catch (Throwable $e) {
            $this->error("Gagal membaca sampel data dari [{$targetTable}]: " . $e->getMessage());
            return Command::FAILURE;
        }

        $this->newLine();
        $this->info('✓ Inspeksi Phase 1 Selesai dengan Sukses!');
        $this->line('<info>Database ARKAS berhasil dibaca langsung secara READ-ONLY tanpa modifikasi data.</info>');

        return Command::SUCCESS;
    }
}
