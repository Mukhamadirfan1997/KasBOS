<?php

namespace App\Http\Controllers;

use App\Models\K7bPenutupan;
use App\Models\PemeriksaanKas;
use App\Models\RincianPecahan;
use App\Services\Arkas\ArkasClient;
use App\Services\Arkas\Repositories\ArkasK7bRepository;
use App\Services\Arkas\Repositories\ArkasSekolahRepository;
use App\Services\PenutupanKasService;
use App\Services\PengaturanService;
use App\Support\Format;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class K7cController extends Controller
{
    public function __construct(
        protected ArkasClient $client,
        protected ArkasSekolahRepository $sekolahRepo,
        protected ArkasK7bRepository $k7bRepo,
        protected PengaturanService $pengaturan,
        protected PenutupanKasService $penutupan,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->buildFormData($request);
        $existing = null;

        if ($request->filled('edit')) {
            $existing = PemeriksaanKas::with('rincian')->find((int) $request->input('edit'));
        }

        $data['existing'] = $existing;

        return view('k7c.index', $data);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'pemeriksaan_id' => ['nullable', 'integer', 'exists:pemeriksaan_kas,id'],
            'tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'id_anggaran' => ['required', 'string', 'max:64'],
            'bulan' => ['required', 'integer', 'min:1', 'max:12'],
            'tanggal_pemeriksaan' => ['required', 'date'],
            'tempat' => ['nullable', 'string', 'max:150'],
            'dasar_saldo' => ['required', 'in:tunai,bank_tunai'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'pecahan' => ['nullable', 'array'],
            'pecahan.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'ttd_kepala_nama' => ['nullable', 'string', 'max:150'],
            'ttd_kepala_nip' => ['nullable', 'string', 'max:40'],
            'ttd_bendahara_nama' => ['nullable', 'string', 'max:150'],
            'ttd_bendahara_nip' => ['nullable', 'string', 'max:40'],
            'ttd_komite_nama' => ['nullable', 'string', 'max:150'],
            'ttd_komite_nip' => ['nullable', 'string', 'max:40'],
            'sk_kepala_nomor' => ['nullable', 'string', 'max:120'],
            'sk_kepala_tanggal' => ['nullable', 'date'],
            'sk_bendahara_nomor' => ['nullable', 'string', 'max:120'],
            'sk_bendahara_tanggal' => ['nullable', 'date'],
        ]);

        try {
            $this->client->connect();
            $anggaran = $this->sekolahRepo->anggaran($validated['id_anggaran']);
            $sekolah = $this->sekolahRepo->sekolah();
            $saldo = $this->k7bRepo->saldoBulan($validated['id_anggaran'], (int) $validated['bulan']);
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['k7c' => 'Data ARKAS belum dapat diakses. Silakan coba lagi beberapa saat lagi.']);
        }

        if ($anggaran === null || $saldo === null) {
            return back()->withInput()->withErrors([
                'k7c' => 'Data saldo untuk bulan tersebut belum tersedia.',
            ]);
        }

        $saldoBank = (float) $saldo['saldo_akhir_bank'];
        $saldoTunai = (float) $saldo['saldo_akhir_tunai'];
        $saldoMenurutBuku = $validated['dasar_saldo'] === 'bank_tunai'
            ? $saldoBank + $saldoTunai
            : $saldoTunai;

        $k7bAcuan = $this->penutupan->build(
            $anggaran['id_anggaran'],
            (int) $anggaran['tahun_anggaran'],
            (int) $validated['bulan']
        );
        $tanggalAcuan = (string) ($k7bAcuan['tanggal_penutupan'] ?? $validated['tanggal_pemeriksaan']);

        $counts = $this->penutupan->normalizeCounts($validated['pecahan'] ?? []);

        if ($this->penutupan->totalCounts($counts) === 0) {
            if (! empty($validated['pemeriksaan_id'])) {
                $existingModel = PemeriksaanKas::with('rincian')->find((int) $validated['pemeriksaan_id']);
                if ($existingModel) {
                    foreach ($existingModel->rincian as $r) {
                        $counts[$r->jenis . '-' . $r->pecahan] = (int) $r->jumlah_lembar;
                    }
                }
            }

            if ($this->penutupan->totalCounts($counts) === 0) {
                if ($k7bAcuan === null || ! $k7bAcuan['punya_rincian']) {
                    return back()->withInput()->withErrors([
                        'k7c' => 'Rincian uang fisik belum diisi di formulir K7B. Buka menu K7B, isi jumlah lembar/keping untuk bulan ini, simpan, lalu kembali ke K7C.',
                    ]);
                }

                $counts = $k7bAcuan['counts'];
            }
        }

        $rincian = [];
        $jumlahFisik = 0.0;

        foreach (config('k7b.pecahan') as $item) {
            $key = $item['jenis'] . '-' . $item['nilai'];
            $jumlah = (int) ($counts[$key] ?? 0);
            if ($jumlah <= 0) {
                continue;
            }
            $subtotal = $jumlah * (int) $item['nilai'];
            $jumlahFisik += $subtotal;
            $rincian[] = [
                'pecahan' => (int) $item['nilai'],
                'jenis' => $item['jenis'],
                'jumlah_lembar' => $jumlah,
                'subtotal' => $subtotal,
            ];
        }

        $selisih = $jumlahFisik - $saldoMenurutBuku;
        if (abs($selisih) < 1) {
            $selisih = 0.0;
        }

        $penjab = $this->sekolahRepo->penjabPadaTanggal((int) $anggaran['tahun_anggaran'], $tanggalAcuan);
        if (($penjab['id_penjab'] ?? '') === '' && ! empty($anggaran['id_penjab'])) {
            $penjab = $this->sekolahRepo->penjabById((string) $anggaran['id_penjab']);
        }
        if (($penjab['id_penjab'] ?? '') === '') {
            $penjab = $this->sekolahRepo->penjab((int) $anggaran['tahun_anggaran']);
        }
        $this->pengaturan->pastikanRiwayatAwal($penjab);
        $ttd = $this->pengaturan->penandatangan($penjab + $sekolah);
        $skDefault = $this->pengaturan->skEfektif($tanggalAcuan, $ttd);

        $ttdFinal = [
            'nama_kepala_sekolah' => trim((string) ($validated['ttd_kepala_nama'] ?? '')) ?: $ttd['kepala_nama'],
            'nip_kepala_sekolah' => trim((string) ($validated['ttd_kepala_nip'] ?? '')) ?: $ttd['kepala_nip'],
            'nama_bendahara' => trim((string) ($validated['ttd_bendahara_nama'] ?? '')) ?: $ttd['bendahara_nama'],
            'nip_bendahara' => trim((string) ($validated['ttd_bendahara_nip'] ?? '')) ?: $ttd['bendahara_nip'],
            'nama_komite' => trim((string) ($validated['ttd_komite_nama'] ?? '')) ?: $ttd['komite_nama'],
            'nip_komite' => trim((string) ($validated['ttd_komite_nip'] ?? '')) ?: $ttd['komite_nip'],
        ];

        $skFinal = [
            'sk_kepala_nomor' => trim((string) ($validated['sk_kepala_nomor'] ?? '')) ?: ($skDefault['kepala']['nomor_sk'] ?: null),
            'sk_kepala_tanggal' => ($validated['sk_kepala_tanggal'] ?? null) ?: ($skDefault['kepala']['tanggal_sk'] ?: null),
            'sk_bendahara_nomor' => trim((string) ($validated['sk_bendahara_nomor'] ?? '')) ?: ($skDefault['bendahara']['nomor_sk'] ?: null),
            'sk_bendahara_tanggal' => ($validated['sk_bendahara_tanggal'] ?? null) ?: ($skDefault['bendahara']['tanggal_sk'] ?: null),
        ];

        $payload = [
            'sekolah_npsn' => $sekolah['npsn'] ?? null,
            'sekolah_nama' => $sekolah['nama'] ?? null,
            'tahun' => $anggaran['tahun_anggaran'],
            'id_anggaran' => $anggaran['id_anggaran'],
            'nama_sumber_dana' => $anggaran['nama_sumber_dana'],
            'bulan' => (int) $validated['bulan'],
            'tanggal_pemeriksaan' => $validated['tanggal_pemeriksaan'],
            'tempat' => trim((string) ($validated['tempat'] ?? '')) ?: null,
            'dasar_saldo' => $validated['dasar_saldo'],
            'saldo_bank_buku' => $saldoBank,
            'saldo_tunai_buku' => $saldoTunai,
            'saldo_menurut_buku' => $saldoMenurutBuku,
            'jumlah_uang_fisik' => $jumlahFisik,
            'selisih' => $selisih,
            'keterangan' => trim((string) ($validated['keterangan'] ?? '')) ?: null,
            'user_id' => auth()->id(),
        ] + $ttdFinal + $skFinal;

        $penjelasanK7b = trim((string) ($validated['keterangan'] ?? ''));
        $penutupanLama = K7bPenutupan::where('id_anggaran', $anggaran['id_anggaran'])
            ->where('bulan', (int) $validated['bulan'])
            ->first();
        $penjelasanBaru = $penjelasanK7b !== ''
            ? $this->penutupan->penyimpananPenjelasan($penjelasanK7b, $selisih)
            : $penutupanLama?->penjelasan_perbedaan;

        $pemeriksaan = DB::transaction(function () use ($validated, $payload, $rincian, $counts, $anggaran, $penjelasanBaru): PemeriksaanKas {
            if (! empty($validated['pemeriksaan_id'])) {
                $model = PemeriksaanKas::findOrFail((int) $validated['pemeriksaan_id']);
                $model->update($payload);
                $model->rincian()->delete();
            } else {
                $model = PemeriksaanKas::create($payload);
            }

            foreach ($rincian as $row) {
                $model->rincian()->create($row);
            }

            // Sinkronkan kembali ke formulir K7B agar K7B dan K7C selalu memakai rincian yang sama.
            K7bPenutupan::updateOrCreate(
                ['id_anggaran' => $anggaran['id_anggaran'], 'bulan' => (int) $validated['bulan']],
                [
                    'tahun' => (int) $anggaran['tahun_anggaran'],
                    'pecahan' => $counts,
                    'penjelasan_perbedaan' => $penjelasanBaru,
                ]
            );

            return $model;
        });

        return redirect()->route('k7c.selesai', $pemeriksaan);
    }

    public function selesai(PemeriksaanKas $pemeriksaan): View
    {
        return view('k7c.selesai', ['p' => $pemeriksaan]);
    }

    public function riwayat(): View
    {
        $items = PemeriksaanKas::withCount('rincian')->latest('tanggal_pemeriksaan')->latest('id')->paginate(15);

        return view('k7c.riwayat', ['items' => $items]);
    }

    public function cetak(PemeriksaanKas $pemeriksaan, Request $request): Response
    {
        $pemeriksaan->load('rincian');

        try {
            $this->client->connect();
            $sekolah = $this->sekolahRepo->sekolah();
            $anggaran = $this->sekolahRepo->anggaran($pemeriksaan->id_anggaran);
            $penjab = ! empty($anggaran['id_penjab'])
                ? $this->sekolahRepo->penjabById((string) $anggaran['id_penjab'])
                : $this->sekolahRepo->penjab($pemeriksaan->tahun);
            if (($penjab['id_penjab'] ?? '') === '') {
                $penjab = $this->sekolahRepo->penjab($pemeriksaan->tahun);
            }
        } catch (Throwable) {
            $sekolah = ['nama' => $pemeriksaan->sekolah_nama, 'npsn' => $pemeriksaan->sekolah_npsn, 'alamat' => '', 'kepsek' => '', 'nip_kepsek' => ''];
            $anggaran = null;
            $penjab = [];
        }

        $ttd = $this->pengaturan->penandatangan($penjab + $sekolah);
        try {
            if ($penjab !== []) {
                $this->pengaturan->pastikanRiwayatAwal($penjab);
            }
            $skEfektif = $this->pengaturan->skEfektif($pemeriksaan->tanggal_pemeriksaan->format('Y-m-d'), $ttd);
            $sk = [
                'sk_kepala_nomor' => $skEfektif['kepala']['nomor_sk'],
                'sk_kepala_tanggal' => $skEfektif['kepala']['tanggal_sk'],
                'sk_bendahara_nomor' => $skEfektif['bendahara']['nomor_sk'],
                'sk_bendahara_tanggal' => $skEfektif['bendahara']['tanggal_sk'],
            ];
        } catch (Throwable) {
            $sk = $this->pengaturan->suratKeputusan();
        }
        $kertas = \App\Support\UkuranKertas::resolve($request->query('ukuran'));

        $pdf = Pdf::loadView('k7c.pdf', [
            'p' => $pemeriksaan,
            'sekolah' => $sekolah,
            'anggaran' => $anggaran,
            'ttd' => $ttd,
            'sk' => $sk,
            'kertas' => $kertas,
            'logo' => $this->pengaturan->logoDataUri(),
            'tanggalCetak' => now(),
        ])->setPaper($kertas['point'], 'portrait')->setOptions(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);

        $filename = 'K7C_' . $pemeriksaan->tanggal_pemeriksaan->format('Ymd') . '_' . Format::slug((string) $pemeriksaan->nama_sumber_dana) . '.pdf';

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    public function destroy(PemeriksaanKas $pemeriksaan): RedirectResponse
    {
        $pemeriksaan->delete();

        return redirect()->route('k7c.riwayat')->with('status', 'Data pemeriksaan kas berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFormData(Request $request): array
    {
        $data = [
            'error' => null,
            'tahun' => (int) $request->input('tahun', 0),
            'tahunList' => [],
            'sumberList' => [],
            'idAnggaran' => (string) $request->input('id_anggaran', ''),
            'anggaran' => null,
            'bulan' => (int) $request->input('bulan', 0),
            'bulanList' => [],
            'saldo' => null,
            'sekolah' => [],
            'ttd' => [],
            'sk' => [],
            'sk_efektif' => [],
            'perubahan_penandatangan' => [],
            'logo' => null,
            'pecahan' => config('k7b.pecahan'),
            'dasarSaldo' => (string) $request->input('dasar_saldo', 'tunai'),
            'k7b' => null,
        ];

        try {
            $this->client->connect();
            $data['sekolah'] = $this->sekolahRepo->sekolah();
            $data['tahunList'] = $this->sekolahRepo->tahunTersedia();

            if ($data['tahun'] === 0) {
                $data['tahun'] = (int) ($data['tahunList'][0] ?? (int) date('Y'));
            }

            $data['sumberList'] = $this->sekolahRepo->sumberDana($data['tahun']);

            $idTersedia = array_column($data['sumberList'], 'id_anggaran');
            if ($data['idAnggaran'] === '' || ! in_array($data['idAnggaran'], $idTersedia, true)) {
                $data['idAnggaran'] = (string) ($idTersedia[0] ?? '');
                // ID anggaran berganti (mis. tahun diganti) → pilih bulan tersedia secara otomatis.
                $data['bulan'] = 0;
            }

            if ($data['idAnggaran'] !== '') {
                $data['anggaran'] = $this->sekolahRepo->anggaran($data['idAnggaran']);
                if ($data['anggaran'] !== null) {
                    $data['tahun'] = $data['anggaran']['tahun_anggaran'];
                    $data['bulanList'] = $this->k7bRepo->bulanTersedia($data['idAnggaran']);

                    if ($data['bulan'] === 0 || ! in_array($data['bulan'], $data['bulanList'], true)) {
                        $data['bulan'] = (int) (end($data['bulanList']) ?: 0);
                    }

                    if ($data['bulan'] > 0) {
                        $data['saldo'] = $this->k7bRepo->saldoBulan($data['idAnggaran'], $data['bulan']);
                        $data['k7b'] = $this->penutupan->build(
                            $data['idAnggaran'],
                            (int) $data['tahun'],
                            (int) $data['bulan']
                        );
                    }
                }
            }

            $tanggalAcuan = (string) ($data['k7b']['tanggal_penutupan'] ?? date('Y-m-d'));
            $penjab = $this->sekolahRepo->penjabPadaTanggal((int) $data['tahun'], $tanggalAcuan);
            if (($penjab['id_penjab'] ?? '') === '' && ! empty($data['anggaran']['id_penjab'])) {
                $penjab = $this->sekolahRepo->penjabById((string) $data['anggaran']['id_penjab']);
            }
            if (($penjab['id_penjab'] ?? '') === '') {
                $penjab = $this->sekolahRepo->penjab((int) $data['tahun']);
            }
            $this->pengaturan->pastikanRiwayatAwal($penjab);
            $data['ttd'] = $this->pengaturan->penandatangan($penjab + $data['sekolah']);
            $data['sk'] = $this->pengaturan->suratKeputusan();
            $data['sk_efektif'] = $this->pengaturan->skEfektif($tanggalAcuan, $data['ttd']);
            $data['perubahan_penandatangan'] = $this->pengaturan->deteksiPerubahanPenandatangan($penjab, $tanggalAcuan);
            $data['logo'] = $this->pengaturan->logoDataUri();
        } catch (Throwable $e) {
            $data['error'] = $e->getMessage();
        }

        return $data;
    }
}
