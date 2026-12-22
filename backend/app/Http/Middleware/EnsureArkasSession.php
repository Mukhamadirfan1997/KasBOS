<?php

namespace App\Http\Middleware;

use App\Services\Arkas\ArkasDbIdentity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Memastikan sesi login masih terikat dengan database ARKAS yang sama.
 * Jika arkas.db diganti dengan sekolah lain, sesi diakhiri dan user login ulang.
 */
class EnsureArkasSession
{
    public function __construct(protected ArkasDbIdentity $identity) {}

    public function handle(Request $request, Closure $next): Response
    {
        $bound = $request->session()->get('arkas.ability');

        if (! is_string($bound) || $bound === '') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Sesi Anda telah berakhir. Silakan masuk kembali.',
            ]);
        }

        try {
            $current = $this->identity->ability();
        } catch (Throwable) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Data ARKAS belum dapat diakses. Silakan masuk kembali.',
            ]);
        }

        if (! hash_equals($bound, $current)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'email' => 'Data sekolah pada ARKAS telah berubah. Silakan masuk kembali.',
            ]);
        }

        return $next($request);
    }
}
