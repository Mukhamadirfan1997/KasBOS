<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Arkas\ArkasDbIdentity;
use App\Services\Arkas\ArkasClient;
use App\Services\Arkas\Repositories\ArkasSekolahRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class AuthController extends Controller
{
    public function showLogin(ArkasClient $client, ArkasSekolahRepository $sekolahRepo): View
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        $sekolah = null;
        $connectionError = null;

        try {
            $client->connect();
            $sekolah = $sekolahRepo->sekolah();
        } catch (Throwable $e) {
            $connectionError = $this->friendlyError($e);
        }

        return view('auth.login', [
            'sekolah' => $sekolah,
            'connectionError' => $connectionError,
        ]);
    }

    public function login(Request $request, ArkasClient $client, ArkasSekolahRepository $sekolahRepo, ArkasDbIdentity $identity): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        try {
            $client->connect();
            $identityData = $identity->current();
            $pengguna = $sekolahRepo->penggunaByEmail($credentials['email']);
        } catch (Throwable $e) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => $this->friendlyError($e),
            ]);
        }

        if (! $pengguna) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'Akun ARKAS tidak ditemukan. Periksa kembali alamat email Anda.',
            ]);
        }

        if ((int) ($pengguna['status_approval'] ?? 0) !== 1 || (int) ($pengguna['soft_delete'] ?? 0) !== 0) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'Akun ARKAS belum disetujui atau sudah tidak aktif.',
            ]);
        }

        if (! $this->passwordMatches((string) $pengguna['password'], $credentials['password'])) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'Email atau password ARKAS yang Anda masukkan salah.',
            ]);
        }

        $email = strtolower(trim((string) $pengguna['email']));
        $name = trim((string) ($pengguna['nama'] ?? '')) ?: $email;

        $user = User::firstOrNew(['email' => $email]);
        if (! $user->exists) {
            $user->password = Hash::make(Str::random(64));
        }
        $user->name = $name;
        $user->save();

        Auth::login($user, true);
        $request->session()->regenerate();
        $request->session()->put('arkas.ability', $identity->ability($identityData));
        $request->session()->put('arkas.npsn', $identityData['npsn']);
        $request->session()->put('arkas.pengguna_id', (string) ($pengguna['pengguna_id'] ?? ''));

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function passwordMatches(string $stored, string $plain): bool
    {
        $stored = trim($stored);
        if ($stored === '') {
            return false;
        }

        if (strlen($stored) === 32 && ctype_xdigit($stored)) {
            return hash_equals(strtolower($stored), md5($plain));
        }

        if (strlen($stored) === 40 && ctype_xdigit($stored)) {
            return hash_equals(strtolower($stored), sha1($plain));
        }

        return hash_equals($stored, $plain);
    }

    private function friendlyError(Throwable $e): string
    {
        $message = $e->getMessage();

        if (str_contains($message, 'does not exist')) {
            return 'Aplikasi ARKAS belum terpasang atau belum pernah dibuka di komputer ini. Silakan pasang dan buka ARKAS terlebih dahulu.';
        }

        if (str_contains($message, 'FFI')) {
            return 'Komponen aplikasi belum lengkap. Silakan pasang ulang KasBOS atau hubungi pengembang.';
        }

        if (str_contains($message, 'SQLite3 DLL')) {
            return 'Aplikasi ARKAS belum terpasang lengkap di komputer ini. Silakan pasang ulang ARKAS Desktop.';
        }

        if (str_contains($message, 'passphrase') || str_contains($message, 'SQLCipher')) {
            return 'Data ARKAS belum dapat diakses. Pastikan ARKAS Desktop sudah terpasang dan pernah dibuka di komputer ini.';
        }

        return 'Terjadi kendala saat menghubungkan ke ARKAS. Silakan coba lagi beberapa saat lagi.';
    }
}
