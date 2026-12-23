<?php

namespace App\Http\Controllers;

use App\Models\K7bCatatan;
use App\Models\K7bPenutupan;
use App\Services\Arkas\ArkasClient;
use App\Services\Arkas\Repositories\ArkasK7bRepository;
use App\Services\Arkas\Repositories\ArkasSekolahRepository;
use App\Services\PenutupanKasService;
use App\Services\PengaturanService;
use App\Support\UkuranKertas;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Throwable;

class K7bController extends Controller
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
        $data = $this->buildData($request);

        return view('k7b.index', $data);
    }

    public function cetak(Request $request): Response
    {
        $data = $this->buildData($request);
        abort_if(isset($data['error']), 503, $data['error'] ?? 'Data ARKAS tidak tersedia');
        abort_if(empty($data['register']), 404, 'Tidak ada data register untuk periode yang dipilih.');
        abort_if(empty($data['formulir']), 404, 'Data penutupan kas untuk bulan yang dipilih tidak ditemukan.');

        $kertas = UkuranKertas::resolve($request->query('ukuran'));

        $pdf = Pdf::loadView('k7b.pdf', [
            'formulir' => $data['formulir'],
            'kertas' => $kertas,
            'sekolah' => $data['sekolah'],
            'tahun' => $data['tahun'],
            'anggaran' => $data['anggaran'],
            'tanggalCetak' => now(),
        ])->setPaper($kertas['point'], 'portrait')
            ->setOptions(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);

        $bulanNama = \App\Support\Format::slug($data['formulir']['nama_bulan']);
        $sumber = \App\Support\Format::slug((string) ($data['anggaran']['nama_sumber_dana'] ?? 'BOS'));
        $filename = "K7B_{$sumber}_{$bulanNama}_{$data['tahun']}.pdf";

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    public function saveCatatan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tahun' => ['required', 'integer'],
            'id_anggaran' => ['required', 'string', 'max:64'],
            'keterangan' => ['nullable', 'array'],
            'keterangan.*' => ['nullable', 'string', 'max:500'],
            'bulan_dari' => ['nullable', 'integer', 'min:1', 'max:12'],
            'bulan_sampai' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        foreach (($validated['keterangan'] ?? []) as $bulan => $keterangan) {
            $bulan = (int) $bulan;
            if ($bulan < 1 || $bulan > 12) {
                continue;
            }

            K7bCatatan::updateOrCreate(
                ['id_anggaran' => $validated['id_anggaran'], 'bulan' => $bulan],
                ['tahun' => (int) $validated['tahun'], 'keterangan' => trim((string) $keterangan) ?: null]
            );
        }

        return redirect()->route('k7b.index', array_filter([
            'tahun' => $validated['tahun'],
            'id_anggaran' => $validated['id_anggaran'],
            'bulan_dari' => $validated['bulan_dari'] ?? null,
            'bulan_sampai' => $validated['bulan_sampai'] ?? null,
        ]))->with('status', 'Catatan K7B berhasil disimpan.');
    }

    public function saveFormulir(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tahun' => ['required', 'integer'],
            'id_anggaran' => ['required', 'string', 'max:64'],
            'bulan' => ['required', 'integer', 'min:1', 'max:12'],
            'penjelasan_perbedaan' => ['nullable', 'string', 'max:1000'],
            'pecahan' => ['nullable', 'array'],
            'pecahan.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'bulan_dari' => ['nullable', 'integer', 'min:1', 'max:12'],
            'bulan_sampai' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        $counts = [];
        foreach (config('k7b.pecahan') as $item) {
            $key = $item['jenis'] . '-' . $item['nilai'];
            $counts[$key] = max(0, (int) ($validated['pecahan'][$key] ?? 0));
        }

        $formulirHitung = $this->penutupan->build(
            $validated['id_anggaran'],
            (int) $validated['tahun'],
            (int) $validated['bulan'],
            $counts
        );
        $penjelasan = $this->penutupan->penyimpananPenjelasan(
            $validated['penjelasan_perbedaan'] ?? null,
            (float) ($formulirHitung['perbedaan'] ?? 0)
        );

        K7bPenutupan::updateOrCreate(
            ['id_anggaran' => $validated['id_anggaran'], 'bulan' => (int) $validated['bulan']],
            [
                'tahun' => (int) $validated['tahun'],
                'pecahan' => $counts,
                'penjelasan_perbedaan' => $penjelasan,
            ]
        );

        return redirect()->route('k7b.index', array_filter([
            'tahun' => $validated['tahun'],
            'id_anggaran' => $validated['id_anggaran'],
            'bulan_dari' => $validated['bulan_dari'] ?? null,
            'bulan_sampai' => $validated['bulan_sampai'] ?? null,
        ]))->with('status', 'Rincian formulir K7B berhasil disimpan.');
    }

    /**
     * @return array<string, mixed>
     */
    private function buildData(Request $request): array
    {
        $data = [
            'error' => null,
            'tahun' => (int) $request->input('tahun', 0),
            'tahunList' => [],
            'sumberList' => [],
            'idAnggaran' => (string) $request->input('id_anggaran', ''),
            'anggaran' => null,
            'bulanDari' => max(1, min(12, (int) $request->input('bulan_dari', 1))),
            'bulanSampai' => max(1, min(12, (int) $request->input('bulan_sampai', 12))),
            'register' => [],
            'total' => [],
            'catatan' => [],
            'sekolah' => [],
            'ttd' => [],
            'logo' => null,
            'pecahan' => config('k7b.pecahan'),
            'pecahanPerBulan' => [],
            'formulir' => null,
            'kertas' => UkuranKertas::resolve($request->input('ukuran')),
            'ukuranList' => UkuranKertas::daftar(),
            'ukuranDefault' => UkuranKertas::defaultKey(),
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
            }

            if ($data['idAnggaran'] === '') {
                return $data;
            }

            $data['anggaran'] = $this->sekolahRepo->anggaran($data['idAnggaran']);
            if ($data['anggaran'] === null) {
                $data['error'] = 'Sumber dana yang dipilih tidak ditemukan. Silakan pilih sumber dana lain.';

                return $data;
            }

            $data['tahun'] = $data['anggaran']['tahun_anggaran'];

            if ($data['bulanDari'] > $data['bulanSampai']) {
                [$data['bulanDari'], $data['bulanSampai']] = [$data['bulanSampai'], $data['bulanDari']];
            }

            $data['register'] = $this->k7bRepo->register(
                $data['idAnggaran'],
                $data['tahun'],
                $data['bulanDari'],
                $data['bulanSampai']
            );

            $total = [
                'awal_bank' => 0.0, 'awal_tunai' => 0.0,
                'penerimaan' => 0.0, 'pengeluaran' => 0.0, 'tarik_tunai' => 0.0,
                'akhir_bank' => 0.0, 'akhir_tunai' => 0.0,
            ];
            foreach ($data['register'] as $row) {
                $total['awal_bank'] += $row['saldo_awal_bank'];
                $total['awal_tunai'] += $row['saldo_awal_tunai'];
                $total['penerimaan'] += $row['penerimaan'];
                $total['pengeluaran'] += $row['pengeluaran'];
                $total['tarik_tunai'] += $row['tarik_tunai'] ?? 0.0;
                $total['akhir_bank'] += $row['saldo_akhir_bank'];
                $total['akhir_tunai'] += $row['saldo_akhir_tunai'];
            }
            $data['total'] = $total;

            $data['catatan'] = K7bCatatan::where('id_anggaran', $data['idAnggaran'])
                ->pluck('keterangan', 'bulan')
                ->map(fn ($v) => (string) ($v ?? ''))
                ->all();

            $data['pecahanPerBulan'] = K7bPenutupan::where('id_anggaran', $data['idAnggaran'])
                ->where('tahun', $data['tahun'])
                ->get()
                ->mapWithKeys(fn (K7bPenutupan $p) => [
                    (int) $p->bulan => $this->penutupan->nilaiPecahan((array) ($p->pecahan ?? [])),
                ])
                ->all();

            // Pemeriksaan fisik: bandingkan kas tunai menurut buku dengan jumlah pecahan yang diisi di K7B.
            foreach ($data['register'] as &$row) {
                $nilaiPecahan = $data['pecahanPerBulan'][$row['bulan']] ?? null;
                $selisihPemeriksaan = (float) $row['saldo_akhir_tunai'] - (float) ($nilaiPecahan ?? 0);

                $row['nilai_pecahan'] = $nilaiPecahan;
                $row['selisih_pemeriksaan'] = $selisihPemeriksaan;
                $row['status_pemeriksaan'] = $nilaiPecahan === null
                    ? 'belum'
                    : (abs($selisihPemeriksaan) < 0.5 ? 'cocok' : 'selisih');
            }
            unset($row);

            $penjab = ! empty($data['anggaran']['id_penjab'] ?? null)
                ? $this->sekolahRepo->penjabById((string) $data['anggaran']['id_penjab'])
                : $this->sekolahRepo->penjab($data['tahun']);
            if (($penjab['id_penjab'] ?? '') === '') {
                $penjab = $this->sekolahRepo->penjab($data['tahun']);
            }
            $data['ttd'] = $this->pengaturan->penandatangan($penjab + $data['sekolah']);
            $data['logo'] = $this->pengaturan->logoDataUri();

            $data['formulir'] = $this->buildFormulir($data);
        } catch (Throwable $e) {
            $data['error'] = $e->getMessage();
        }

        return $data;
    }

    /**
     * Data formulir BOS-K7b untuk bulan penutupan terpilih, dilengkapi nama penanda tangan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private function buildFormulir(array $data): ?array
    {
        $formulir = $this->penutupan->build(
            (string) $data['idAnggaran'],
            (int) $data['tahun'],
            (int) $data['bulanSampai']
        );

        if ($formulir === null) {
            return null;
        }

        $formulir['sumber_dana'] = (string) ($data['anggaran']['nama_sumber_dana'] ?? '');
        $formulir['nama_pemegang_kas'] = (string) ($data['ttd']['bendahara_nama'] ?? '');
        $formulir['nip_bendahara'] = (string) ($data['ttd']['bendahara_nip'] ?? '');
        $formulir['nama_kepala'] = (string) ($data['ttd']['kepala_nama'] ?? '');
        $formulir['nip_kepala'] = (string) ($data['ttd']['kepala_nip'] ?? '');

        return $formulir;
    }
}
