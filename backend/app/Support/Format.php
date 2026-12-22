<?php

namespace App\Support;

class Format
{
    public static function rupiah(float|int|string|null $amount, bool $withPrefix = true): string
    {
        $value = (float) ($amount ?? 0);
        $formatted = number_format(abs($value), 0, ',', '.');
        $sign = $value < 0 ? '-' : '';

        return ($withPrefix ? 'Rp ' : '') . $sign . $formatted;
    }

    public static function angka(float|int|string|null $amount): string
    {
        return number_format((float) ($amount ?? 0), 0, ',', '.');
    }

    /**
     * Angka tanpa desimal; nilai nol ditampilkan sebagai tanda strip seperti formulir ARKAS.
     */
    public static function angkaAtauStrip(float|int|string|null $amount): string
    {
        $value = (float) ($amount ?? 0);
        if (abs($value) < 0.5) {
            return '-';
        }

        return ($value < 0 ? '-' : '') . number_format(abs($value), 0, ',', '.');
    }

    public static function tanggalIndo(?string $date): string
    {
        if (! $date) {
            return '';
        }

        try {
            $carbon = \Carbon\Carbon::parse($date);
        } catch (\Throwable) {
            return $date;
        }

        $bulan = config('k7b.nama_bulan')[$carbon->month] ?? $carbon->format('F');

        return $carbon->day . ' ' . $bulan . ' ' . $carbon->year;
    }

    public static function hariTanggalIndo(?string $date): string
    {
        if (! $date) {
            return '';
        }

        try {
            $carbon = \Carbon\Carbon::parse($date);
        } catch (\Throwable) {
            return $date;
        }

        $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][$carbon->dayOfWeek] ?? '';

        return trim($hari . ', ' . self::tanggalIndo($date));
    }

    public static function slug(?string $text): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', (string) $text), '_') ?: 'Dokumen';
    }

    public static function terbilang(float|int $number): string
    {
        $number = (int) round(abs($number));
        if ($number === 0) {
            return 'nol';
        }

        $satuan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        $convert = function (int $n) use (&$convert, $satuan): string {
            if ($n < 12) {
                return $satuan[$n];
            }
            if ($n < 20) {
                return $convert($n - 10) . ' belas';
            }
            if ($n < 100) {
                return $convert(intdiv($n, 10)) . ' puluh ' . $convert($n % 10);
            }
            if ($n < 200) {
                return 'seratus ' . $convert($n - 100);
            }
            if ($n < 1000) {
                return $convert(intdiv($n, 100)) . ' ratus ' . $convert($n % 100);
            }
            if ($n < 2000) {
                return 'seribu ' . $convert($n - 1000);
            }
            if ($n < 1000000) {
                return $convert(intdiv($n, 1000)) . ' ribu ' . $convert($n % 1000);
            }
            if ($n < 1000000000) {
                return $convert(intdiv($n, 1000000)) . ' juta ' . $convert($n % 1000000);
            }
            if ($n < 1000000000000) {
                return $convert(intdiv($n, 1000000000)) . ' miliar ' . $convert($n % 1000000000);
            }

            return $convert(intdiv($n, 1000000000000)) . ' triliun ' . $convert($n % 1000000000000);
        };

        return trim(preg_replace('/\s+/', ' ', $convert($number)));
    }
}
