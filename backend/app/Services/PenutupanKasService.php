<?php

namespace App\Services;

use App\Models\K7bPenutupan;
use App\Models\PemeriksaanKas;
use App\Services\Arkas\Repositories\ArkasK7bRepository;
use App\Support\Format;
use Carbon\Carbon;

/**
 * Sumber data tunggal untuk penutupan kas K7B/K7C.
 *
 * Rincian uang fisik disimpan sekali di K7B (tabel k7b_penutupan) lalu dipakai
 * bersama oleh K7B dan K7C, sehingga pengguna tidak perlu menginput dua kali.
 */
class PenutupanKasService
{
    public function __construct(
        protected ArkasK7bRepository $k7bRepo,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function build(string $idAnggaran, int $tahun, int $bulan, ?array $countsOverride = null): ?array
    {
        if ($idAnggaran === '' || $bulan < 1) {
            return null;
        }

        $row = $this->k7bRepo->register($idAnggaran, $tahun, $bulan, $bulan)[$bulan] ?? null;
        if ($row === null) {
            return null;
        }

        $prevRow = null;
        if ($bulan > 1) {
            $prevRow = $this->k7bRepo->register($idAnggaran, $tahun, $bulan - 1, $bulan - 1)[$bulan - 1] ?? null;
        }

        $tanggalPenutupan = ($row['tanggal_finish'] ?? '') !== ''
            ? (string) $row['tanggal_finish']
            : Carbon::create($tahun, $bulan, 1)->endOfMonth()->toDateString();

        $tanggalLalu = ($prevRow['tanggal_finish'] ?? '') !== ''
            ? (string) $prevRow['tanggal_finish']
            : Carbon::create($tahun, $bulan, 1)->subDay()->toDateString();

        $saved = K7bPenutupan::where('id_anggaran', $idAnggaran)->where('bulan', $bulan)->first();
        $counts = $countsOverride ?? $saved?->pecahan ?: $this->pecahanDariK7c($idAnggaran, $tahun, $bulan);
        $counts = $this->normalizeCounts($counts);

        $kertas = [];
        $logam = [];
        $subKertas = 0.0;
        $subLogam = 0.0;

        foreach (config('k7b.pecahan') as $item) {
            $key = $item['jenis'] . '-' . $item['nilai'];
            $jumlah = (int) ($counts[$key] ?? 0);
            $subtotal = (float) ($jumlah * (int) $item['nilai']);
            $entry = [
                'key' => $key,
                'jenis' => $item['jenis'],
                'nilai' => (int) $item['nilai'],
                'jumlah' => $jumlah,
                'subtotal' => $subtotal,
            ];

            if ($item['jenis'] === 'kertas') {
                $kertas[] = $entry;
                $subKertas += $subtotal;
            } else {
                $logam[] = $entry;
                $subLogam += $subtotal;
            }
        }

        $bank = (float) $row['saldo_akhir_bank'];
        $saldoTunaiBuku = (float) $row['saldo_akhir_tunai'];
        $saldoBuku = $bank + $saldoTunaiBuku;
        $jumlahKas = $subKertas + $subLogam + $bank;
        $perbedaan = $saldoBuku - $jumlahKas;

        // Selisih pecahan rupiah (mis. akibat pembulatan data) dianggap nol.
        if (abs($perbedaan) < 1) {
            $perbedaan = 0.0;
        }

        $adaRincian = ($subKertas + $subLogam) > 0;

        $penjelasanOtomatis = $this->autoPenjelasan($perbedaan);
        $penjelasanTersimpan = trim((string) ($saved?->penjelasan_perbedaan ?? ''));
        $penjelasanKustom = $penjelasanTersimpan !== '';
        $penjelasan = $penjelasanKustom ? $penjelasanTersimpan : $penjelasanOtomatis;

        // Formulir BOS-K7b: D = saldo awal (bank + tunai) + pencairan bulan ini,
        // K = realisasi belanja bulan ini, sehingga A (D - K) = saldo akhir.
        $penerimaanFormulir = (float) $row['saldo_awal_bank'] + (float) $row['saldo_awal_tunai'] + (float) $row['penerimaan'];

        return [
            'bulan' => $bulan,
            'nama_bulan' => (string) $row['nama_bulan'],
            'tahun' => $tahun,
            'tanggal_penutupan' => $tanggalPenutupan,
            'tanggal_penutupan_teks' => Format::tanggalIndo($tanggalPenutupan),
            'tanggal_lalu_teks' => Format::tanggalIndo($tanggalLalu),
            'tanggal_finish' => (string) ($row['tanggal_finish'] ?? ''),
            'penerimaan' => $penerimaanFormulir,
            'penerimaan_bulan_ini' => (float) $row['penerimaan'],
            'pengeluaran' => (float) $row['pengeluaran'],
            'saldo_buku' => $saldoBuku,
            'saldo_kas' => $jumlahKas,
            'bank' => $bank,
            'saldo_tunai_buku' => $saldoTunaiBuku,
            'kertas' => $kertas,
            'logam' => $logam,
            'sub_kertas' => $subKertas,
            'sub_logam' => $subLogam,
            'sub_bank' => $bank,
            'jumlah' => $jumlahKas,
            'perbedaan' => $perbedaan,
            'penjelasan' => $penjelasan,
            'penjelasan_otomatis' => $penjelasanOtomatis,
            'penjelasan_kustom' => $penjelasanKustom,
            'counts' => $counts,
            'punya_rincian' => $adaRincian,
            'tersimpan' => $saved !== null,
        ];
    }

    public function autoPenjelasan(float $perbedaan): string
    {
        if (abs($perbedaan) < 1) {
            return 'Tidak ada perbedaan antara Saldo Buku dan Saldo Kas.';
        }

        return 'Terdapat perbedaan sebesar Rp ' . Format::angka(abs($perbedaan)) . ' antara Saldo Buku dan Saldo Kas.';
    }

    /**
     * Teks yang disimpan ke kolom penjelasan: null bila kosong atau sama dengan
     * kalimat otomatis, agar penjelasan tetap mengikuti perubahan selisih.
     */
    public function penyimpananPenjelasan(?string $teks, float $perbedaan): ?string
    {
        $teks = trim((string) $teks);
        if ($teks === '' || $teks === $this->autoPenjelasan($perbedaan)) {
            return null;
        }

        return $teks;
    }

    /**
     * Lengkapi semua kunci pecahan (termasuk nol) agar konsisten saat disimpan.
     *
     * @param  array<string, mixed>  $counts
     * @return array<string, int>
     */
    public function normalizeCounts(array $counts): array
    {
        $normalized = [];
        foreach (config('k7b.pecahan') as $item) {
            $key = $item['jenis'] . '-' . $item['nilai'];
            $normalized[$key] = max(0, (int) ($counts[$key] ?? 0));
        }

        return $normalized;
    }

    public function totalCounts(array $counts): int
    {
        return array_sum($this->normalizeCounts($counts));
    }

    public function nilaiPecahan(array $counts): float
    {
        $normalized = $this->normalizeCounts($counts);
        $total = 0.0;
        foreach (config('k7b.pecahan') as $item) {
            $key = $item['jenis'] . '-' . $item['nilai'];
            $total += ((int) ($normalized[$key] ?? 0)) * (int) $item['nilai'];
        }

        return $total;
    }

    /**
     * Rincian dari pemeriksaan K7C terakhir untuk bulan yang sama (bila K7B belum disimpan).
     *
     * @return array<string, int>
     */
    public function pecahanDariK7c(string $idAnggaran, int $tahun, int $bulan): array
    {
        $pemeriksaan = PemeriksaanKas::with('rincian')
            ->where('id_anggaran', $idAnggaran)
            ->where('tahun', $tahun)
            ->where('bulan', $bulan)
            ->latest('tanggal_pemeriksaan')
            ->latest('id')
            ->first();

        if (! $pemeriksaan) {
            return [];
        }

        $counts = [];
        foreach ($pemeriksaan->rincian as $r) {
            $counts[$r->jenis . '-' . $r->pecahan] = (int) $r->jumlah_lembar;
        }

        return $counts;
    }
}
