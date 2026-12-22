<?php

namespace App\Support;

use App\Models\AppSetting;
use Throwable;

/**
 * Pilihan ukuran kertas PDF: A4, F4/Folio, dan Letter (portrait).
 */
class UkuranKertas
{
    /**
     * @return array<string, array{label: string, keterangan: string, point: array<int, float>}>
     */
    public static function daftar(): array
    {
        return (array) config('k7b.ukuran_kertas', []);
    }

    public static function defaultKey(): string
    {
        $fallback = (string) config('k7b.ukuran_kertas_default', 'a4');

        try {
            $key = strtolower(trim((string) AppSetting::get('ukuran_kertas', $fallback)));
        } catch (Throwable) {
            $key = $fallback;
        }

        return array_key_exists($key, self::daftar()) ? $key : $fallback;
    }

    /**
     * @return array{key: string, label: string, keterangan: string, point: array<int, float>, orientation: string}
     */
    public static function resolve(?string $pilihan = null): array
    {
        $daftar = self::daftar();
        $key = strtolower(trim((string) $pilihan));

        if ($key === '' || ! array_key_exists($key, $daftar)) {
            $key = self::defaultKey();
        }

        $item = $daftar[$key] ?? ['label' => strtoupper($key), 'keterangan' => '', 'point' => [0, 0, 595.28, 841.89]];

        return [
            'key' => $key,
            'label' => (string) $item['label'],
            'keterangan' => (string) ($item['keterangan'] ?? ''),
            'point' => $item['point'],
            'orientation' => 'portrait',
        ];
    }
}
