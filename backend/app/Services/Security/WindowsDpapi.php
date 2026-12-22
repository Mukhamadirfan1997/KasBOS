<?php

namespace App\Services\Security;

use FFI;
use RuntimeException;

/**
 * Windows Data Protection API wrapper.
 *
 * The protected blob can only be decrypted by the same Windows user on the
 * same machine, so copying %APPDATA% to another account/PC does not reveal
 * the ARKAS passphrase.
 */
class WindowsDpapi
{
    private const UI_FORBIDDEN = 0x1;

    private ?FFI $crypt32 = null;

    private ?FFI $kernel32 = null;

    public static function isAvailable(): bool
    {
        return PHP_OS_FAMILY === 'Windows' && extension_loaded('ffi');
    }

    public function protect(string $plain): string
    {
        [$crypt32, $kernel32] = $this->ffi();

        $length = strlen($plain);
        $buffer = $crypt32->new("unsigned char[$length]");
        FFI::memcpy($buffer, $plain, $length);

        $input = $crypt32->new('DATA_BLOB');
        $input->cbData = $length;
        $input->pbData = $crypt32->cast('unsigned char *', $buffer);

        $output = $crypt32->new('DATA_BLOB');
        $ok = $crypt32->CryptProtectData(
            FFI::addr($input),
            null,
            null,
            null,
            null,
            self::UI_FORBIDDEN,
            FFI::addr($output)
        );

        if (! $ok) {
            throw new RuntimeException('Gagal melindungi passphrase dengan DPAPI Windows.');
        }

        try {
            return FFI::string($output->pbData, $output->cbData);
        } finally {
            $kernel32->LocalFree($output->pbData);
        }
    }

    public function unprotect(string $blob): string
    {
        [$crypt32, $kernel32] = $this->ffi();

        $length = strlen($blob);
        $buffer = $crypt32->new("unsigned char[$length]");
        FFI::memcpy($buffer, $blob, $length);

        $input = $crypt32->new('DATA_BLOB');
        $input->cbData = $length;
        $input->pbData = $crypt32->cast('unsigned char *', $buffer);

        $output = $crypt32->new('DATA_BLOB');
        $ok = $crypt32->CryptUnprotectData(
            FFI::addr($input),
            null,
            null,
            null,
            null,
            self::UI_FORBIDDEN,
            FFI::addr($output)
        );

        if (! $ok) {
            throw new RuntimeException('Passphrase tidak dapat dibuka untuk akun Windows ini.');
        }

        try {
            return FFI::string($output->pbData, $output->cbData);
        } finally {
            $kernel32->LocalFree($output->pbData);
        }
    }

    /**
     * @return array{FFI, FFI}
     */
    private function ffi(): array
    {
        if (! self::isAvailable()) {
            throw new RuntimeException('DPAPI Windows tidak tersedia.');
        }

        if ($this->crypt32 === null) {
            $this->crypt32 = FFI::cdef(<<<'CDEF'
typedef struct _DATA_BLOB {
    unsigned long cbData;
    unsigned char *pbData;
} DATA_BLOB;
int CryptProtectData(DATA_BLOB *pDataIn, void *szDataDescr, DATA_BLOB *pOptionalEntropy, void *pvReserved, void *pPromptStruct, unsigned long dwFlags, DATA_BLOB *pDataOut);
int CryptUnprotectData(DATA_BLOB *pDataIn, void **ppszDataDescr, DATA_BLOB *pOptionalEntropy, void *pvReserved, void *pPromptStruct, unsigned long dwFlags, DATA_BLOB *pDataOut);
CDEF, 'crypt32.dll');
        }

        if ($this->kernel32 === null) {
            $this->kernel32 = FFI::cdef('void LocalFree(void *hMem);', 'kernel32.dll');
        }

        return [$this->crypt32, $this->kernel32];
    }
}
