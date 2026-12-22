<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\PenandatanganSk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PengaturanService
{
    public const TTD_KEYS = [
        'ttd_kepala_nama',
        'ttd_kepala_nip',
        'ttd_bendahara_nama',
        'ttd_bendahara_nip',
        'ttd_komite_nama',
        'ttd_komite_nip',
        'tempat_ttd',
    ];

    public const SK_KEYS = [
        'sk_kepala_nomor',
        'sk_kepala_tanggal',
        'sk_bendahara_nomor',
        'sk_bendahara_tanggal',
    ];

    /**
     * Gabungkan penanda tangan ARKAS (default) dengan override dari Pengaturan.
     *
     * @param  array<string, string>  $arkas
     * @return array{kepala_nama: string, kepala_nip: string, bendahara_nama: string, bendahara_nip: string, komite_nama: string, komite_nip: string, tempat: string}
     */
    public function penandatangan(array $arkas = []): array
    {
        $override = fn (string $key): string => trim((string) AppSetting::get($key, ''));

        return [
            'kepala_nama' => $override('ttd_kepala_nama') ?: (string) ($arkas['ks'] ?? $arkas['kepsek'] ?? ''),
            'kepala_nip' => $override('ttd_kepala_nip') ?: (string) ($arkas['nip_ks'] ?? $arkas['nip_kepsek'] ?? ''),
            'bendahara_nama' => $override('ttd_bendahara_nama') ?: (string) ($arkas['bendahara'] ?? ''),
            'bendahara_nip' => $override('ttd_bendahara_nip') ?: (string) ($arkas['nip_bendahara'] ?? ''),
            'komite_nama' => $override('ttd_komite_nama') ?: (string) ($arkas['komite'] ?? ''),
            'komite_nip' => $override('ttd_komite_nip') ?: (string) ($arkas['nip_komite'] ?? ''),
            'tempat' => $override('tempat_ttd'),
        ];
    }

    public function logoPath(): ?string
    {
        foreach (['logo-sekolah.png', 'logo-sekolah.jpg', 'logo-sekolah.jpeg'] as $name) {
            $path = public_path('uploads/' . $name);
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    public function logoDataUri(): ?string
    {
        $path = $this->logoPath();
        if (! $path) {
            return null;
        }

        $data = @file_get_contents($path);
        if ($data === false) {
            return null;
        }

        $mime = mime_content_type($path) ?: 'image/png';

        return 'data:' . $mime . ';base64,' . base64_encode($data);
    }

    /**
     * @return array<string, string>
     */
    public function ttdOverrides(): array
    {
        $result = [];
        foreach (self::TTD_KEYS as $key) {
            $result[$key] = (string) AppSetting::get($key, '');
        }

        return $result;
    }

    public function simpanTtd(array $data): void
    {
        foreach (self::TTD_KEYS as $key) {
            AppSetting::set($key, trim((string) ($data[$key] ?? '')), 'string', 'Override penanda tangan / tempat tanda tangan');
        }
    }

    /**
     * @return array{sk_kepala_nomor: string, sk_kepala_tanggal: string, sk_bendahara_nomor: string, sk_bendahara_tanggal: string}
     */
    public function suratKeputusan(): array
    {
        $result = [];
        foreach (self::SK_KEYS as $key) {
            $result[$key] = trim((string) AppSetting::get($key, ''));
        }

        return $result;
    }

    public function simpanSuratKeputusan(array $data): void
    {
        foreach (self::SK_KEYS as $key) {
            AppSetting::set($key, trim((string) ($data[$key] ?? '')), 'string', 'Nomor/tanggal Surat Keputusan untuk K7C');
        }
    }

    /**
     * Riwayat SK penandatangan (Kepala Sekolah & Bendahara) berdasarkan periode berlaku.
     *
     * @return \Illuminate\Support\Collection<int, PenandatanganSk>
     */
    public function daftarSk()
    {
        return PenandatanganSk::query()
            ->orderBy('jenis')
            ->orderByRaw("COALESCE(berlaku_mulai, tanggal_sk, '1900-01-01') DESC")
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Isi riwayat dari pengaturan SK lama sekali saja, memakai data penjab ARKAS sebagai nama/NIP awal.
     *
     * @param  array<string, mixed>  $penjab
     */
    public function pastikanRiwayatAwal(array $penjab): void
    {
        if (PenandatanganSk::query()->exists()) {
            return;
        }

        $legacy = $this->suratKeputusan();
        $map = [
            'kepala' => ['nama' => 'ks', 'nip' => 'nip_ks'],
            'bendahara' => ['nama' => 'bendahara', 'nip' => 'nip_bendahara'],
        ];

        foreach ($map as $jenis => $keys) {
            $nama = trim((string) ($penjab[$keys['nama']] ?? ''));
            $nomor = $legacy['sk_' . $jenis . '_nomor'] ?? '';
            if ($nama === '' && $nomor === '') {
                continue;
            }

            $tanggal = $legacy['sk_' . $jenis . '_tanggal'] ?? null;
            PenandatanganSk::create([
                'jenis' => $jenis,
                'nama' => $nama ?: '-',
                'nip' => trim((string) ($penjab[$keys['nip']] ?? '')) ?: null,
                'nomor_sk' => $nomor ?: null,
                'tanggal_sk' => $tanggal ?: null,
                'berlaku_mulai' => $tanggal ?: null,
                'berlaku_sampai' => ($penjab['tanggal_selesai'] ?? '') ?: null,
                'id_penjab' => ($penjab['id_penjab'] ?? '') ?: null,
            ]);
        }
    }

    /**
     * SK yang berlaku untuk satu peran pada tanggal tertentu (atau terbaru bila tanggal kosong).
     *
     * @return array{jenis: string, nama: string, nip: string, nomor_sk: string, tanggal_sk: string, berlaku_mulai: string, berlaku_sampai: string, id_penjab: string, keterangan: string, sumber: string, id: int|null}|null
     */
    public function skUntuk(string $jenis, ?string $tanggal = null): ?array
    {
        $base = fn () => PenandatanganSk::query()->where('jenis', $jenis);
        $order = "COALESCE(berlaku_mulai, tanggal_sk, '1900-01-01') DESC";
        $row = null;

        if ($tanggal) {
            $row = $base()
                ->where(function ($q) use ($tanggal): void {
                    $q->whereNull('berlaku_mulai')->orWhere('berlaku_mulai', '<=', $tanggal);
                })
                ->where(function ($q) use ($tanggal): void {
                    $q->whereNull('berlaku_sampai')->orWhere('berlaku_sampai', '>=', $tanggal);
                })
                ->orderByRaw($order)
                ->orderByDesc('id')
                ->first();

            if (! $row) {
                $row = $base()
                    ->where(function ($q) use ($tanggal): void {
                        $q->whereNull('berlaku_mulai')->orWhere('berlaku_mulai', '<=', $tanggal);
                    })
                    ->orderByRaw($order)
                    ->orderByDesc('id')
                    ->first();
            }

            if (! $row) {
                $row = $base()->orderByRaw("COALESCE(berlaku_mulai, tanggal_sk, '1900-01-01') ASC")->orderBy('id')->first();
            }
        } else {
            $row = $base()->orderByRaw($order)->orderByDesc('id')->first();
        }

        if (! $row) {
            return null;
        }

        return [
            'id' => $row->id,
            'jenis' => (string) $row->jenis,
            'nama' => (string) $row->nama,
            'nip' => (string) ($row->nip ?? ''),
            'nomor_sk' => (string) ($row->nomor_sk ?? ''),
            'tanggal_sk' => $row->tanggal_sk?->format('Y-m-d') ?? '',
            'berlaku_mulai' => $row->berlaku_mulai?->format('Y-m-d') ?? '',
            'berlaku_sampai' => $row->berlaku_sampai?->format('Y-m-d') ?? '',
            'id_penjab' => (string) ($row->id_penjab ?? ''),
            'keterangan' => (string) ($row->keterangan ?? ''),
            'sumber' => 'riwayat',
        ];
    }

    /**
     * SK efektif untuk Kepala Sekolah & Bendahara, dengan cadangan pengaturan SK lama.
     *
     * @param  array<string, string>  $ttd
     * @return array{kepala: array<string, mixed>, bendahara: array<string, mixed>}
     */
    public function skEfektif(?string $tanggal = null, array $ttd = []): array
    {
        $legacy = $this->suratKeputusan();
        $map = [
            'kepala' => ['nama' => 'kepala_nama', 'nip' => 'kepala_nip'],
            'bendahara' => ['nama' => 'bendahara_nama', 'nip' => 'bendahara_nip'],
        ];
        $result = [];

        foreach ($map as $jenis => $keys) {
            $row = $this->skUntuk($jenis, $tanggal);
            if ($row === null) {
                $row = [
                    'id' => null,
                    'jenis' => $jenis,
                    'nama' => (string) ($ttd[$keys['nama']] ?? ''),
                    'nip' => (string) ($ttd[$keys['nip']] ?? ''),
                    'nomor_sk' => (string) ($legacy['sk_' . $jenis . '_nomor'] ?? ''),
                    'tanggal_sk' => (string) ($legacy['sk_' . $jenis . '_tanggal'] ?? ''),
                    'berlaku_mulai' => '',
                    'berlaku_sampai' => '',
                    'id_penjab' => '',
                    'keterangan' => '',
                    'sumber' => 'pengaturan',
                ];
            }
            $result[$jenis] = $row;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpanSk(array $data): PenandatanganSk
    {
        return DB::transaction(function () use ($data): PenandatanganSk {
            $sk = PenandatanganSk::create([
                'jenis' => $data['jenis'],
                'nama' => trim((string) $data['nama']),
                'nip' => trim((string) ($data['nip'] ?? '')) ?: null,
                'nomor_sk' => trim((string) ($data['nomor_sk'] ?? '')) ?: null,
                'tanggal_sk' => $data['tanggal_sk'] ?? null,
                'berlaku_mulai' => $data['berlaku_mulai'] ?? null,
                'berlaku_sampai' => $data['berlaku_sampai'] ?? null,
                'id_penjab' => trim((string) ($data['id_penjab'] ?? '')) ?: null,
                'keterangan' => trim((string) ($data['keterangan'] ?? '')) ?: null,
            ]);

            // Hanya SK baru yang masih berjalan (tanpa tanggal selesai) yang menutup SK lama.
            // SK historis dengan tanggal selesai eksplisit tidak memotong SK yang masih berjalan.
            if (empty($data['berlaku_sampai'])) {
                $this->rapikanPeriodeSk($sk->jenis);
            }

            return $sk->fresh();
        });
    }

    /**
     * Tutup masa berlaku SK lama yang masih terbuka bila sudah ada SK baru sesudahnya.
     * Contoh: SK lama mulai 2023-12-05 lalu ditambah SK baru mulai 2024-01-01,
     * maka SK lama otomatis berlaku sampai 2023-12-31.
     */
    public function rapikanPeriodeSk(string $jenis): void
    {
        $rows = PenandatanganSk::query()
            ->where('jenis', $jenis)
            ->orderByRaw("COALESCE(berlaku_mulai, tanggal_sk, '1900-01-01') ASC")
            ->orderBy('id')
            ->get();

        foreach ($rows as $i => $row) {
            if ($row->berlaku_sampai !== null) {
                continue;
            }

            $mulai = $row->berlaku_mulai ?? $row->tanggal_sk;
            if ($mulai === null) {
                continue;
            }

            $berikutnya = null;
            for ($j = $i + 1; $j < $rows->count(); $j++) {
                $calon = $rows[$j]->berlaku_mulai ?? $rows[$j]->tanggal_sk;
                if ($calon !== null && $calon->gt($mulai)) {
                    $berikutnya = $calon;
                    break;
                }
            }

            if ($berikutnya !== null) {
                $row->berlaku_sampai = Carbon::parse($berikutnya->toDateString())->subDay();
                $row->save();
            }
        }
    }

    public function hapusSk(PenandatanganSk $sk): void
    {
        DB::transaction(function () use ($sk): void {
            $jenis = $sk->jenis;
            $sk->delete();
            $this->rapikanPeriodeSk($jenis);
        });
    }

    /**
     * Deteksi pergantian Kepala Sekolah / Bendahara dengan membandingkan data penjab ARKAS
     * terhadap SK yang tersimpan untuk tanggal tertentu.
     *
     * @param  array<string, mixed>  $arkas  baris sekolah_penjab ARKAS
     * @return array<string, array{jenis: string, label: string, arkas_nama: string, arkas_nip: string, arkas_mulai: string, arkas_selesai: string, sk_nama: string, sk_nip: string, sk_nomor: string, berlaku_mulai: string, berlaku_sampai: string, id_penjab: string, tahun: int}>
     */
    public function deteksiPerubahanPenandatangan(array $arkas, ?string $tanggal = null): array
    {
        $map = [
            'kepala' => ['nama' => 'ks', 'nip' => 'nip_ks', 'label' => 'Kepala Sekolah'],
            'bendahara' => ['nama' => 'bendahara', 'nip' => 'nip_bendahara', 'label' => 'Bendahara'],
        ];
        $normal = static fn (?string $v): string => strtolower((string) preg_replace('/[^a-z0-9]+/i', '', (string) $v));
        $result = [];

        foreach ($map as $jenis => $keys) {
            $sk = $this->skUntuk($jenis, $tanggal);
            if ($sk === null) {
                continue;
            }

            $arkasNama = trim((string) ($arkas[$keys['nama']] ?? ''));
            $arkasNip = trim((string) ($arkas[$keys['nip']] ?? ''));
            if ($arkasNama === '' && $arkasNip === '') {
                continue;
            }

            $namaBeda = $arkasNama !== '' && $normal($arkasNama) !== $normal($sk['nama']);
            $nipBeda = $arkasNip !== '' && $normal($arkasNip) !== $normal($sk['nip']);
            if (! $namaBeda && ! $nipBeda) {
                continue;
            }

            $result[$jenis] = [
                'jenis' => $jenis,
                'label' => $keys['label'],
                'arkas_nama' => $arkasNama,
                'arkas_nip' => $arkasNip,
                'arkas_mulai' => (string) ($arkas['tanggal_mulai'] ?? ''),
                'arkas_selesai' => (string) ($arkas['tanggal_selesai'] ?? ''),
                'sk_nama' => $sk['nama'],
                'sk_nip' => $sk['nip'],
                'sk_nomor' => $sk['nomor_sk'],
                'berlaku_mulai' => $sk['berlaku_mulai'],
                'berlaku_sampai' => $sk['berlaku_sampai'],
                'id_penjab' => (string) ($arkas['id_penjab'] ?? ''),
                'tahun' => (int) ($arkas['tahun'] ?? 0),
            ];
        }

        return $result;
    }

    /**
     * Pindai semua periode penjab ARKAS (bukan hanya tahun berjalan) untuk menemukan
     * pergantian Kepala Sekolah / Bendahara yang SK-nya belum tercatat.
     *
     * @param  array<int, array<string, mixed>>  $daftarPenjab
     * @return array<int, array<string, mixed>>
     */
    public function deteksiSemuaPerubahanPenandatangan(array $daftarPenjab): array
    {
        $today = date('Y-m-d');
        $hasil = [];
        $urut = 0;

        foreach ($daftarPenjab as $row) {
            $mulai = (string) ($row['tanggal_mulai'] ?? '');
            $selesai = (string) ($row['tanggal_selesai'] ?? '');
            $tahun = (int) ($row['tahun'] ?? 0);

            if ($mulai !== '' && $selesai !== '' && $today >= $mulai && $today <= $selesai) {
                $acuan = $today;
            } elseif ($selesai !== '') {
                $acuan = $selesai;
            } elseif ($mulai !== '') {
                $acuan = $mulai;
            } elseif ($tahun > 0) {
                $acuan = $tahun . '-12-31';
            } else {
                $acuan = $today;
            }

            foreach ($this->deteksiPerubahanPenandatangan($row, $acuan) as $jenis => $item) {
                $kunci = $jenis . '|' . ($item['id_penjab'] ?: $tahun . '|' . $urut++);
                $hasil[$kunci] = $item;
            }
        }

        return array_values($hasil);
    }

    /**
     * @return array{key: string, label: string, keterangan: string, point: array<int, float>, orientation: string}
     */
    public function ukuranKertas(?string $pilihan = null): array
    {
        return \App\Support\UkuranKertas::resolve($pilihan);
    }

    public function simpanUkuranKertas(string $key): void
    {
        if (array_key_exists($key, \App\Support\UkuranKertas::daftar())) {
            AppSetting::set('ukuran_kertas', $key, 'string', 'Ukuran kertas default PDF');
        }
    }
}
