<?php

namespace App\Console\Commands;

use App\Services\Security\SecretStore;
use Illuminate\Console\Command;

class ArkasPasswordSetCommand extends Command
{
    protected $signature = 'arkas:password:set';

    protected $description = 'Simpan passphrase database ARKAS secara terenkripsi di app_settings';

    public function handle(SecretStore $secrets): int
    {
        $password = (string) $this->secret('Masukkan passphrase database ARKAS:');

        if ($password === '') {
            $this->error('Passphrase wajib diisi.');

            return Command::FAILURE;
        }

        $confirmation = (string) $this->secret('Ulangi passphrase database ARKAS:');

        if ($password !== $confirmation) {
            $this->error('Konfirmasi passphrase tidak cocok. Tidak ada perubahan yang disimpan.');

            return Command::FAILURE;
        }

        $secrets->setArkasPassword($password);

        $this->info('Passphrase ARKAS berhasil disimpan terenkripsi di app_settings.');

        if ((string) config('arkas.password') !== '') {
            $this->warn('ARKAS_DB_PASSWORD masih ada di .env. Hapus baris tersebut agar tidak tersimpan plaintext.');
        }

        return Command::SUCCESS;
    }
}
