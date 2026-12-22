<?php

namespace App\Services\Arkas\Repositories;

use App\Services\Arkas\ArkasClient;

/**
 * Membaca identitas sekolah, penanda tangan, tahun, dan sumber dana dari arkas.db (read-only).
 */
class ArkasSekolahRepository
{
    public function __construct(protected ArkasClient $client) {}

    private function escape(string $value): string
    {
        return str_replace("'", "''", $value);
    }

    /**
     * Profil sekolah dari mst_sekolah.
     *
     * @return array{nama: string, npsn: string, alamat: string, kepsek: string, nip_kepsek: string, sekolah_id: string}
     */
    public function sekolah(): array
    {
        $row = $this->client->selectOne(
            'SELECT sekolah_id, nama, npsn, alamat, kepsek, nip_kepsek FROM mst_sekolah ORDER BY (soft_delete = 0) DESC LIMIT 1;'
        ) ?? [];

        return [
            'sekolah_id' => (string) ($row['sekolah_id'] ?? ''),
            'nama' => (string) ($row['nama'] ?? ''),
            'npsn' => (string) ($row['npsn'] ?? ''),
            'alamat' => (string) ($row['alamat'] ?? ''),
            'kepsek' => (string) ($row['kepsek'] ?? ''),
            'nip_kepsek' => (string) ($row['nip_kepsek'] ?? ''),
        ];
    }

    /**
     * Penanda tangan untuk tahun tertentu (ks, bendahara, komite).
     *
     * @return array{id_penjab: string, ks: string, nip_ks: string, bendahara: string, nip_bendahara: string, komite: string, nip_komite: string, tahun: int, tanggal_mulai: string, tanggal_selesai: string}
     */
    public function penjab(?int $tahun = null): array
    {
        $sql = 'SELECT id_penjab, ks, nip_ks, bendahara, nip_bendahara, komite, nip_komite, tahun, tanggal_mulai, tanggal_selesai
                FROM sekolah_penjab WHERE soft_delete = 0';

        if ($tahun !== null) {
            $sql .= ' AND tahun = ' . (int) $tahun;
        }

        $sql .= ' ORDER BY tahun DESC, tanggal_mulai DESC, last_update DESC LIMIT 1;';

        $row = $this->client->selectOne($sql) ?? [];

        return $this->mapPenjab($row);
    }

    /**
     * Penanda tangan yang berlaku pada tanggal tertentu (mis. tanggal tutup kas),
     * dengan cadangan penanda tangan terbaru pada tahun tersebut.
     *
     * @return array{id_penjab: string, ks: string, nip_ks: string, bendahara: string, nip_bendahara: string, komite: string, nip_komite: string, tahun: int, tanggal_mulai: string, tanggal_selesai: string}
     */
    public function penjabPadaTanggal(?int $tahun = null, ?string $tanggal = null): array
    {
        if (! $tanggal) {
            return $this->penjab($tahun);
        }

        $tanggal = date('Y-m-d', strtotime($tanggal));
        $sql = 'SELECT id_penjab, ks, nip_ks, bendahara, nip_bendahara, komite, nip_komite, tahun, tanggal_mulai, tanggal_selesai
                FROM sekolah_penjab WHERE soft_delete = 0
                  AND (tanggal_mulai IS NULL OR tanggal_mulai = \'\' OR tanggal_mulai <= \'' . $this->escape($tanggal) . '\')
                  AND (tanggal_selesai IS NULL OR tanggal_selesai = \'\' OR tanggal_selesai >= \'' . $this->escape($tanggal) . '\')';

        if ($tahun !== null) {
            $sql .= ' AND tahun = ' . (int) $tahun;
        }

        $sql .= ' ORDER BY tahun DESC, tanggal_mulai DESC, last_update DESC LIMIT 1;';

        $row = $this->client->selectOne($sql) ?? [];
        if (! $row) {
            return $this->penjab($tahun);
        }

        return $this->mapPenjab($row);
    }

    /**
     * Semua baris penanda tangan ARKAS yang masih aktif (untuk deteksi pergantian).
     *
     * @return array<int, array{id_penjab: string, ks: string, nip_ks: string, bendahara: string, nip_bendahara: string, komite: string, nip_komite: string, tahun: int, tanggal_mulai: string, tanggal_selesai: string}>
     */
    public function daftarPenjab(): array
    {
        $rows = $this->client->select(
            'SELECT id_penjab, ks, nip_ks, bendahara, nip_bendahara, komite, nip_komite, tahun, tanggal_mulai, tanggal_selesai
             FROM sekolah_penjab WHERE soft_delete = 0
             ORDER BY tahun DESC, tanggal_mulai DESC, last_update DESC;'
        );

        return array_map(fn (array $row): array => $this->mapPenjab($row), $rows);
    }

    /**
     * Penanda tangan berdasarkan id_penjab yang dipakai suatu anggaran.
     *
     * @return array{id_penjab: string, ks: string, nip_ks: string, bendahara: string, nip_bendahara: string, komite: string, nip_komite: string, tahun: int, tanggal_mulai: string, tanggal_selesai: string}
     */
    public function penjabById(string $idPenjab): array
    {
        if (trim($idPenjab) === '') {
            return $this->mapPenjab([]);
        }

        $row = $this->client->selectOne(
            'SELECT id_penjab, ks, nip_ks, bendahara, nip_bendahara, komite, nip_komite, tahun, tanggal_mulai, tanggal_selesai
             FROM sekolah_penjab WHERE soft_delete = 0 AND id_penjab = \'' . $this->escape($idPenjab) . '\' LIMIT 1;'
        ) ?? [];

        return $this->mapPenjab($row);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{id_penjab: string, ks: string, nip_ks: string, bendahara: string, nip_bendahara: string, komite: string, nip_komite: string, tahun: int, tanggal_mulai: string, tanggal_selesai: string}
     */
    private function mapPenjab(array $row): array
    {
        return [
            'id_penjab' => (string) ($row['id_penjab'] ?? ''),
            'ks' => (string) ($row['ks'] ?? ''),
            'nip_ks' => (string) ($row['nip_ks'] ?? ''),
            'bendahara' => (string) ($row['bendahara'] ?? ''),
            'nip_bendahara' => (string) ($row['nip_bendahara'] ?? ''),
            'komite' => (string) ($row['komite'] ?? ''),
            'nip_komite' => (string) ($row['nip_komite'] ?? ''),
            'tahun' => (int) ($row['tahun'] ?? 0),
            'tanggal_mulai' => (string) ($row['tanggal_mulai'] ?? ''),
            'tanggal_selesai' => (string) ($row['tanggal_selesai'] ?? ''),
        ];
    }

    /**
     * Daftar tahun yang memiliki data tutup buku (aktivasi_bku).
     *
     * @return array<int, int>
     */
    public function tahunTersedia(): array
    {
        $rows = $this->client->select(
            'SELECT DISTINCT a.tahun_anggaran AS tahun
             FROM anggaran a
             INNER JOIN aktivasi_bku ab ON ab.id_anggaran = a.id_anggaran AND ab.soft_delete = 0
             WHERE a.soft_delete = 0
             ORDER BY a.tahun_anggaran DESC;'
        );

        return array_map(static fn (array $r): int => (int) $r['tahun'], $rows);
    }

    /**
     * Daftar sumber dana per tahun yang memiliki data BKU.
     *
     * Satu tahun + sumber dana bisa memiliki beberapa id_anggaran (hasil revisi).
     * Dipilih id_anggaran dengan baris aktivasi_bku aktif terbanyak (paling lengkap).
     *
     * @return array<int, array{id_anggaran: string, id_ref_sumber_dana: int, nama_sumber_dana: string, jumlah_bulan: int}>
     */
    public function sumberDana(int $tahun): array
    {
        $rows = $this->client->select(
            'SELECT a.id_anggaran, a.id_ref_sumber_dana, COALESCE(rsd.nama_sumber_dana, \'Sumber Dana #\' || a.id_ref_sumber_dana) AS nama_sumber_dana,
                    COUNT(ab.id_periode) AS jumlah_bulan
             FROM anggaran a
             INNER JOIN aktivasi_bku ab ON ab.id_anggaran = a.id_anggaran AND ab.soft_delete = 0
             LEFT JOIN ref_sumber_dana rsd ON rsd.id_ref_sumber_dana = a.id_ref_sumber_dana
             WHERE a.soft_delete = 0 AND a.tahun_anggaran = ' . (int) $tahun . '
             GROUP BY a.id_anggaran, a.id_ref_sumber_dana, rsd.nama_sumber_dana
             ORDER BY a.id_ref_sumber_dana ASC, jumlah_bulan DESC, a.last_update DESC;'
        );

        $bySource = [];
        foreach ($rows as $row) {
            $sourceId = (int) $row['id_ref_sumber_dana'];
            $count = (int) $row['jumlah_bulan'];

            if (! isset($bySource[$sourceId]) || $count > $bySource[$sourceId]['jumlah_bulan']) {
                $bySource[$sourceId] = [
                    'id_anggaran' => (string) $row['id_anggaran'],
                    'id_ref_sumber_dana' => $sourceId,
                    'nama_sumber_dana' => trim((string) $row['nama_sumber_dana']),
                    'jumlah_bulan' => $count,
                ];
            }
        }

        return array_values($bySource);
    }

    /**
     * Detail satu anggaran (tahun + sumber dana).
     *
     * @return array{id_anggaran: string, tahun_anggaran: int, id_ref_sumber_dana: int, nama_sumber_dana: string, id_penjab: string}|null
     */
    public function anggaran(string $idAnggaran): ?array
    {
        $row = $this->client->selectOne(
            'SELECT a.id_anggaran, a.tahun_anggaran, a.id_ref_sumber_dana, COALESCE(rsd.nama_sumber_dana, \'\') AS nama_sumber_dana, a.id_penjab
             FROM anggaran a
             LEFT JOIN ref_sumber_dana rsd ON rsd.id_ref_sumber_dana = a.id_ref_sumber_dana
             WHERE a.id_anggaran = \'' . $this->escape($idAnggaran) . '\' AND a.soft_delete = 0
             LIMIT 1;'
        );

        if (! $row) {
            return null;
        }

        return [
            'id_anggaran' => (string) $row['id_anggaran'],
            'tahun_anggaran' => (int) $row['tahun_anggaran'],
            'id_ref_sumber_dana' => (int) $row['id_ref_sumber_dana'],
            'nama_sumber_dana' => trim((string) $row['nama_sumber_dana']),
            'id_penjab' => (string) $row['id_penjab'],
        ];
    }

    /**
     * Cari akun ARKAS berdasarkan email (untuk login).
     *
     * @return array{pengguna_id: string, nama: string, email: string, password: string, status_approval: mixed, soft_delete: mixed}|null
     */
    public function penggunaByEmail(string $email): ?array
    {
        $row = $this->client->selectOne(
            'SELECT pengguna_id, nama, email, password, status_approval, soft_delete
             FROM pengguna
             WHERE lower(email) = \'' . $this->escape(strtolower(trim($email))) . '\'
             LIMIT 1;'
        );

        return $row ?: null;
    }
}
