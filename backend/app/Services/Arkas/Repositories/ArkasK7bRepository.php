<?php

namespace App\Services\Arkas\Repositories;

use App\Services\Arkas\ArkasClient;

/**
 * Register Penutupan Kas (K7B) dan saldo buku untuk K7C.
 *
 * Sumber:
 * - aktivasi_bku : saldo awal/akhir bank & tunai per bulan (id_periode 81..92)
 * - kas_umum     : baris pembuka (ref_bku 8/9) dan mutasi penerimaan/pengeluaran
 */
class ArkasK7bRepository
{
    public function __construct(protected ArkasClient $client) {}

    private function escape(string $value): string
    {
        return str_replace("'", "''", $value);
    }

    /**
     * Baris register penutupan kas per bulan untuk satu id_anggaran.
     *
     * @return array<int, array{
     *   bulan: int, nama_bulan: string, id_periode: int, tanggal_aktivasi: string, tanggal_finish: string,
     *   saldo_awal_bank: float, saldo_awal_tunai: float, saldo_akhir_bank: float, saldo_akhir_tunai: float,
     *   penerimaan: float, pengeluaran: float, netto: float, selisih: float, valid: bool,
     *   tarik_tunai: float, rincian_penerimaan: array<int, float>, rincian_pengeluaran: array<int, float>
     * }>
     */
    public function register(string $idAnggaran, int $tahun, ?int $bulanDari = null, ?int $bulanSampai = null): array
    {
        $escaped = $this->escape($idAnggaran);
        $config = config('k7b');

        $aktivasi = $this->client->select(
            'SELECT id_periode, tanggal_aktivasi, tanggal_finish,
                    COALESCE(saldo_awal_bank, 0) AS saldo_awal_bank,
                    COALESCE(saldo_awal_tunai, 0) AS saldo_awal_tunai,
                    COALESCE(saldo_akhir_bank, 0) AS saldo_akhir_bank,
                    COALESCE(saldo_akhir_tunai, 0) AS saldo_akhir_tunai
             FROM aktivasi_bku
             WHERE soft_delete = 0 AND id_anggaran = \'' . $escaped . '\'
             ORDER BY id_periode ASC;'
        );

        if ($aktivasi === []) {
            return [];
        }

        $rowsPeriode = [];
        foreach ($aktivasi as $row) {
            $rowsPeriode[(int) $row['id_periode']] = $row;
        }

        // Mutasi kas per bulan & jenis BKU
        $mutasiRows = $this->client->select(
            'SELECT CAST(substr(tanggal_transaksi, 6, 2) AS INTEGER) AS bulan,
                    id_ref_bku,
                    COALESCE(SUM(saldo), 0) AS total
             FROM kas_umum
             WHERE soft_delete = 0
               AND id_anggaran = \'' . $escaped . '\'
               AND substr(tanggal_transaksi, 1, 4) = \'' . (int) $tahun . '\'
             GROUP BY bulan, id_ref_bku;'
        );

        $mutasi = [];
        foreach ($mutasiRows as $row) {
            $mutasi[(int) $row['bulan']][(int) $row['id_ref_bku']] = (float) $row['total'];
        }

        // Baris saldo awal yang dicatat ARKAS pada BKU bulan berjalan (ref_bku 8 = bank, 9 = tunai)
        $pembukaRows = $this->client->select(
            'SELECT CAST(substr(tanggal_transaksi, 6, 2) AS INTEGER) AS bulan,
                    id_ref_bku,
                    COALESCE(SUM(saldo), 0) AS total
             FROM kas_umum
             WHERE soft_delete = 0
               AND id_anggaran = \'' . $escaped . '\'
               AND substr(tanggal_transaksi, 1, 4) = \'' . (int) $tahun . '\'
               AND id_ref_bku IN (8, 9)
             GROUP BY bulan, id_ref_bku;'
        );

        $pembuka = [];
        foreach ($pembukaRows as $row) {
            $pembuka[(int) $row['bulan']][(int) $row['id_ref_bku']] = (float) $row['total'];
        }

        $incomeTypes = $config['income'];
        $expenseTypes = $config['expense'];
        $tarikTunaiTypes = $config['tarik_tunai'] ?? [];

        $result = [];
        $bulanDari ??= 1;
        $bulanSampai ??= 12;

        foreach ($config['periode_bulan'] as $idPeriode => $bulan) {
            if ($bulan < $bulanDari || $bulan > $bulanSampai) {
                continue;
            }

            $row = $rowsPeriode[$idPeriode] ?? null;
            if ($row === null) {
                continue;
            }

            $bulanMutasi = $mutasi[$bulan] ?? [];

            $penerimaan = 0.0;
            $pengeluaran = 0.0;
            $tarikTunai = 0.0;
            $rincianPenerimaan = [];
            $rincianPengeluaran = [];

            foreach ($bulanMutasi as $idRefBku => $total) {
                if (in_array($idRefBku, $tarikTunaiTypes, true)) {
                    $tarikTunai += $total;
                }

                if (in_array($idRefBku, $incomeTypes, true)) {
                    $penerimaan += $total;
                    $rincianPenerimaan[$idRefBku] = $total;
                } elseif (in_array($idRefBku, $expenseTypes, true)) {
                    $pengeluaran += $total;
                    $rincianPengeluaran[$idRefBku] = $total;
                }
            }

            $saldoAwalBank = array_key_exists(8, $pembuka[$bulan] ?? [])
                ? $pembuka[$bulan][8]
                : (float) $row['saldo_awal_bank'];
            $saldoAwalTunai = array_key_exists(9, $pembuka[$bulan] ?? [])
                ? $pembuka[$bulan][9]
                : (float) $row['saldo_awal_tunai'];

            $saldoAkhirBank = (float) $row['saldo_akhir_bank'];
            $saldoAkhirTunai = (float) $row['saldo_akhir_tunai'];

            $netto = $penerimaan - $pengeluaran;
            $selisih = ($saldoAwalBank + $saldoAwalTunai + $netto) - ($saldoAkhirBank + $saldoAkhirTunai);

            $result[$bulan] = [
                'bulan' => $bulan,
                'nama_bulan' => $config['nama_bulan'][$bulan] ?? (string) $bulan,
                'id_periode' => (int) $idPeriode,
                'tanggal_aktivasi' => substr((string) $row['tanggal_aktivasi'], 0, 10),
                'tanggal_finish' => substr((string) $row['tanggal_finish'], 0, 10),
                'saldo_awal_bank' => $saldoAwalBank,
                'saldo_awal_tunai' => $saldoAwalTunai,
                'saldo_akhir_bank' => $saldoAkhirBank,
                'saldo_akhir_tunai' => $saldoAkhirTunai,
                'penerimaan' => $penerimaan,
                'pengeluaran' => $pengeluaran,
                'tarik_tunai' => $tarikTunai,
                'netto' => $netto,
                'selisih' => $selisih,
                'valid' => abs($selisih) < 0.01,
                'rincian_penerimaan' => $rincianPenerimaan,
                'rincian_pengeluaran' => $rincianPengeluaran,
            ];
        }

        return $result;
    }

    /**
     * Data satu bulan dari aktivasi_bku untuk saldo menurut buku (K7C).
     *
     * @return array{id_periode: int, bulan: int, saldo_awal_bank: float, saldo_awal_tunai: float, saldo_akhir_bank: float, saldo_akhir_tunai: float, tanggal_finish: string}|null
     */
    public function saldoBulan(string $idAnggaran, int $bulan): ?array
    {
        $idPeriode = 80 + $bulan;
        $row = $this->client->selectOne(
            'SELECT id_periode, tanggal_aktivasi, tanggal_finish,
                    COALESCE(saldo_awal_bank, 0) AS saldo_awal_bank,
                    COALESCE(saldo_awal_tunai, 0) AS saldo_awal_tunai,
                    COALESCE(saldo_akhir_bank, 0) AS saldo_akhir_bank,
                    COALESCE(saldo_akhir_tunai, 0) AS saldo_akhir_tunai
             FROM aktivasi_bku
             WHERE soft_delete = 0 AND id_anggaran = \'' . $this->escape($idAnggaran) . '\'
               AND id_periode = ' . $idPeriode . '
             LIMIT 1;'
        );

        if (! $row) {
            return null;
        }

        return [
            'id_periode' => (int) $row['id_periode'],
            'bulan' => $bulan,
            'saldo_awal_bank' => (float) $row['saldo_awal_bank'],
            'saldo_awal_tunai' => (float) $row['saldo_awal_tunai'],
            'saldo_akhir_bank' => (float) $row['saldo_akhir_bank'],
            'saldo_akhir_tunai' => (float) $row['saldo_akhir_tunai'],
            'tanggal_finish' => substr((string) $row['tanggal_finish'], 0, 10),
        ];
    }

    /**
     * Daftar bulan yang memiliki data tutup buku untuk satu anggaran.
     *
     * @return array<int, int>
     */
    public function bulanTersedia(string $idAnggaran): array
    {
        $rows = $this->client->select(
            'SELECT id_periode FROM aktivasi_bku
             WHERE soft_delete = 0 AND id_anggaran = \'' . $this->escape($idAnggaran) . '\'
             ORDER BY id_periode ASC;'
        );

        $map = config('k7b.periode_bulan');
        $result = [];
        foreach ($rows as $row) {
            $id = (int) $row['id_periode'];
            if (isset($map[$id])) {
                $result[] = $map[$id];
            }
        }

        return $result;
    }

    /**
     * Uji satu query ringan untuk memastikan koneksi & kredensial valid.
     *
     * @return array{nama: string, npsn: string}|null
     */
    public function ping(): ?array
    {
        $row = $this->client->selectOne('SELECT nama, npsn FROM mst_sekolah LIMIT 1;');

        return $row ? ['nama' => (string) $row['nama'], 'npsn' => (string) $row['npsn']] : null;
    }
}
