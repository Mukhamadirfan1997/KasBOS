<?php

namespace App\Http\Controllers;

use App\Services\Arkas\ArkasClient;
use App\Services\Arkas\Repositories\ArkasSekolahRepository;
use App\Services\PengaturanService;
use App\Services\Security\SecretStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class PengaturanController extends Controller
{
    public function __construct(
        protected ArkasClient $client,
        protected ArkasSekolahRepository $sekolahRepo,
        protected PengaturanService $pengaturan,
        protected SecretStore $secrets,
    ) {}

    public function index(Request $request): View
    {
        $diagnostics = [
            'db_path' => (string) config('arkas.path'),
            'dll_path' => (string) config('arkas.dll'),
            'db_exists' => is_file((string) config('arkas.path')),
            'dll_exists' => is_file((string) config('arkas.dll')),
            'ffi' => extension_loaded('ffi'),
            'connected' => false,
            'versions' => null,
            'sekolah' => null,
            'error' => null,
            'has_password_override' => false,
        ];

        try {
            $diagnostics['has_password_override'] = \App\Models\AppSetting::where('key', SecretStore::ARKAS_PASSWORD_KEY)->exists();
        } catch (Throwable) {
            // tabel belum dimigrasi
        }

        try {
            $diagnostics['versions'] = $this->client->getEngineVersions();
            $this->client->connect();
            $diagnostics['connected'] = true;
            $diagnostics['sekolah'] = $this->sekolahRepo->sekolah();
        } catch (Throwable $e) {
            $diagnostics['error'] = $e->getMessage();
        }

        $penjab = [];
        $penjabList = [];
        $perubahan = [];
        if ($diagnostics['connected']) {
            try {
                $penjabList = $this->sekolahRepo->daftarPenjab();
                $penjab = $this->sekolahRepo->penjabPadaTanggal((int) date('Y'), date('Y-m-d'));
                if (($penjab['id_penjab'] ?? '') === '') {
                    $penjab = $this->sekolahRepo->penjab((int) date('Y'));
                }
                $this->pengaturan->pastikanRiwayatAwal($penjab);
                $perubahan = $this->pengaturan->deteksiSemuaPerubahanPenandatangan($penjabList);
            } catch (Throwable) {
                $perubahan = [];
            }
        }

        // Sumber isian formulir tambah SK: bila datang dari tautan peringatan,
        // ambil penjab ARKAS periode yang bermasalah (bukan hanya tahun berjalan).
        $formSumber = ['kepala' => $penjab, 'bendahara' => $penjab];
        $jenisDiminta = (string) $request->query('sk_jenis', '');
        $idPenjabDiminta = (string) $request->query('sk_penjab', '');
        if (in_array($jenisDiminta, ['kepala', 'bendahara'], true) && $idPenjabDiminta !== '' && $penjabList !== []) {
            foreach ($penjabList as $baris) {
                if ((string) ($baris['id_penjab'] ?? '') === $idPenjabDiminta) {
                    $formSumber[$jenisDiminta] = $baris;
                    break;
                }
            }
        }

        try {
            $skList = $this->pengaturan->daftarSk();
        } catch (Throwable) {
            $skList = collect();
        }

        return view('pengaturan.index', [
            'devUnlocked' => $request->session()->get('dev.unlocked', false),
            'diagnostics' => $diagnostics,
            'overrides' => $this->pengaturan->ttdOverrides(),
            'sk' => $this->pengaturan->suratKeputusan(),
            'ttd' => $this->pengaturan->penandatangan($penjab + ($diagnostics['sekolah'] ?? [])),
            'penjab' => $penjab,
            'formSumber' => $formSumber,
            'perubahan' => $perubahan,
            'skList' => $skList,
            'logo' => $this->pengaturan->logoDataUri(),
            'ukuran' => $this->pengaturan->ukuranKertas(),
            'ukuranList' => \App\Support\UkuranKertas::daftar(),
        ]);
    }

    public function simpanSk(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'jenis' => ['required', 'in:kepala,bendahara'],
            'nama' => ['required', 'string', 'max:150'],
            'nip' => ['nullable', 'string', 'max:40'],
            'nomor_sk' => ['nullable', 'string', 'max:120'],
            'tanggal_sk' => ['nullable', 'date'],
            'berlaku_mulai' => ['required', 'date'],
            'berlaku_sampai' => ['nullable', 'date', 'after_or_equal:berlaku_mulai'],
            'id_penjab' => ['nullable', 'string', 'max:64'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $this->pengaturan->simpanSk($validated);

        return redirect()->to(route('pengaturan.index') . '#riwayat-sk')
            ->with('status', 'Riwayat SK penandatangan berhasil ditambahkan.');
    }

    public function hapusSk(\App\Models\PenandatanganSk $sk): RedirectResponse
    {
        $this->pengaturan->hapusSk($sk);

        return redirect()->to(route('pengaturan.index') . '#riwayat-sk')
            ->with('status', 'Riwayat SK penandatangan berhasil dihapus.');
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ttd_kepala_nama' => ['nullable', 'string', 'max:150'],
            'ttd_kepala_nip' => ['nullable', 'string', 'max:40'],
            'ttd_bendahara_nama' => ['nullable', 'string', 'max:150'],
            'ttd_bendahara_nip' => ['nullable', 'string', 'max:40'],
            'ttd_komite_nama' => ['nullable', 'string', 'max:150'],
            'ttd_komite_nip' => ['nullable', 'string', 'max:40'],
            'tempat_ttd' => ['nullable', 'string', 'max:100'],
            'sk_kepala_nomor' => ['nullable', 'string', 'max:120'],
            'sk_kepala_tanggal' => ['nullable', 'date'],
            'sk_bendahara_nomor' => ['nullable', 'string', 'max:120'],
            'sk_bendahara_tanggal' => ['nullable', 'date'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'hapus_logo' => ['nullable', 'boolean'],
            'ukuran_kertas' => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(\App\Support\UkuranKertas::daftar()))],
        ]);

        $this->pengaturan->simpanTtd($validated);
        if ($request->hasAny(\App\Services\PengaturanService::SK_KEYS)) {
            $this->pengaturan->simpanSuratKeputusan($validated);
        }
        if (! empty($validated['ukuran_kertas'])) {
            $this->pengaturan->simpanUkuranKertas($validated['ukuran_kertas']);
        }

        $uploadDir = public_path('uploads');
        if ($request->boolean('hapus_logo')) {
            foreach (['logo-sekolah.png', 'logo-sekolah.jpg', 'logo-sekolah.jpeg'] as $name) {
                @unlink($uploadDir . DIRECTORY_SEPARATOR . $name);
            }
        }

        if ($request->hasFile('logo') && $request->file('logo')->isValid()) {
            if (! is_dir($uploadDir)) {
                @mkdir($uploadDir, 0775, true);
            }
            foreach (['logo-sekolah.png', 'logo-sekolah.jpg', 'logo-sekolah.jpeg'] as $name) {
                @unlink($uploadDir . DIRECTORY_SEPARATOR . $name);
            }
            $ext = strtolower($request->file('logo')->getClientOriginalExtension()) ?: 'png';
            if (! in_array($ext, ['png', 'jpg', 'jpeg'], true)) {
                $ext = 'png';
            }
            $request->file('logo')->move($uploadDir, 'logo-sekolah.' . $ext);
        }

        return redirect()->route('pengaturan.index')->with('status', 'Pengaturan berhasil disimpan.');
    }

    public function unlockDev(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'dev_password' => ['required', 'string', 'max:200'],
        ]);

        $expected = (string) config('arkas.dev_password', '');
        if ($expected === '' || ! hash_equals($expected, $validated['dev_password'])) {
            return redirect()->to(route('pengaturan.index') . '#area-pengembang')
                ->withErrors(['dev_password' => 'Sandi pengembang salah.']);
        }

        $request->session()->put('dev.unlocked', true);

        return redirect()->to(route('pengaturan.index') . '#area-pengembang')
            ->with('status', 'Mode pengembang dibuka untuk sesi ini.');
    }

    public function lockDev(Request $request): RedirectResponse
    {
        $request->session()->forget('dev.unlocked');

        return redirect()->to(route('pengaturan.index') . '#area-pengembang')
            ->with('status', 'Mode pengembang dikunci kembali.');
    }

    public function setPassphrase(Request $request): RedirectResponse
    {
        if (! $request->session()->get('dev.unlocked', false)) {
            abort(403, 'Area pengembang terkunci.');
        }

        $validated = $request->validate([
            'passphrase' => ['required', 'string', 'min:1', 'max:200'],
        ]);

        try {
            $tester = new ArkasClient(config('arkas.path'), $validated['passphrase'], config('arkas.dll'));
            $tester->connect($validated['passphrase']);
            $tester->close();
        } catch (Throwable $e) {
            return back()->withErrors(['passphrase' => 'Passphrase belum dapat membuka data ARKAS. Periksa kembali passphrase Anda.']);
        }

        $this->secrets->setArkasPassword($validated['passphrase']);

        return redirect()->route('pengaturan.index')->with('status', 'Passphrase ARKAS berhasil disimpan dengan aman.');
    }

    public function clearPassphrase(Request $request): RedirectResponse
    {
        if (! $request->session()->get('dev.unlocked', false)) {
            abort(403, 'Area pengembang terkunci.');
        }

        $this->secrets->forgetArkasPassword();

        return redirect()->route('pengaturan.index')->with('status', 'Passphrase manual dihapus. Aplikasi kembali menggunakan pengaturan bawaan ARKAS.');
    }
}
