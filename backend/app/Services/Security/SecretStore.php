<?php

namespace App\Services\Security;

use App\Models\AppSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

class SecretStore
{
    public const ARKAS_PASSWORD_KEY = 'secure_arkas_db_password';

    private const DPAPI_PREFIX = 'dpapi:';

    public function __construct(
        private readonly WindowsDpapi $dpapi,
        private readonly ArkasInstalledSecret $installedSecret,
    ) {
    }

    /**
     * Preferred passphrase. Stored override first, then the passphrase embedded
     * in the locally installed ARKAS Desktop binary.
     */
    public function getArkasPassword(): string
    {
        return $this->getArkasPasswordCandidates()[0] ?? '';
    }

    /**
     * All passphrases worth trying, in priority order. Values are never logged.
     *
     * @return array<int, string>
     */
    public function getArkasPasswordCandidates(): array
    {
        $values = [];

        $stored = $this->readStoredPassword();
        if ($stored !== '') {
            $values[] = $stored;
        }

        foreach ($this->installedSecret->candidates() as $candidate) {
            $values[] = $candidate;
        }

        $legacy = (string) config('arkas.password');
        if ($legacy !== '') {
            if ($stored === '') {
                try {
                    $this->setArkasPassword($legacy);
                } catch (Throwable) {
                    // tabel app_settings belum tersedia; tetap coba passphrase legacy
                }
            }
            $values[] = $legacy;
        }

        return array_values(array_unique(array_filter(
            $values,
            static fn (string $value): bool => $value !== ''
        )));
    }

    private function readStoredPassword(): string
    {
        try {
            $stored = AppSetting::get(self::ARKAS_PASSWORD_KEY);
        } catch (Throwable) {
            return '';
        }

        if (! is_string($stored) || $stored === '') {
            return '';
        }

        if (str_starts_with($stored, self::DPAPI_PREFIX)) {
            try {
                $blob = base64_decode(substr($stored, strlen(self::DPAPI_PREFIX)), true);

                return $this->dpapi->unprotect($blob === false ? '' : $blob);
            } catch (Throwable $e) {
                Log::warning('Gagal membuka passphrase DPAPI: ' . $e->getMessage());

                return '';
            }
        }

        try {
            $plain = Crypt::decryptString($stored);
            $this->setArkasPassword($plain);

            return $plain;
        } catch (DecryptException|Throwable $e) {
            Log::warning('Failed to decrypt ARKAS password from secure store: ' . $e->getMessage());
        }

        return '';
    }

    /**
     * Encrypt and persist a manual override passphrase.
     */
    public function setArkasPassword(string $password): void
    {
        if (WindowsDpapi::isAvailable()) {
            $value = self::DPAPI_PREFIX . base64_encode($this->dpapi->protect($password));
            $description = 'ARKAS DB password (DPAPI, akun Windows)';
        } else {
            $value = Crypt::encryptString($password);
            $description = 'ARKAS DB password (encrypted at rest)';
        }

        AppSetting::set(
            self::ARKAS_PASSWORD_KEY,
            $value,
            'string',
            $description
        );
    }

    public function hasArkasPassword(): bool
    {
        return $this->getArkasPassword() !== '';
    }

    public function forgetArkasPassword(): void
    {
        AppSetting::where('key', self::ARKAS_PASSWORD_KEY)->delete();
    }
}
