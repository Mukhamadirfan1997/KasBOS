<?php

namespace App\Http\Controllers;

use App\Services\Arkas\ArkasClient;
use App\Services\Arkas\Repositories\ArkasK7bRepository;
use App\Services\Arkas\Repositories\ArkasSekolahRepository;
use Illuminate\View\View;
use Throwable;

class DashboardController extends Controller
{
    public function index(
        ArkasClient $client,
        ArkasSekolahRepository $sekolahRepo,
        ArkasK7bRepository $k7bRepo
    ): View {
        $error = null;
        $sekolah = null;
        $tahunList = [];
        $detailTahun = [];

        try {
            $client->connect();
            $sekolah = $sekolahRepo->sekolah();
            $tahunList = $sekolahRepo->tahunTersedia();

            foreach ($tahunList as $tahun) {
                $detailTahun[$tahun] = $sekolahRepo->sumberDana($tahun);
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        return view('dashboard', [
            'sekolah' => $sekolah,
            'tahunList' => $tahunList,
            'detailTahun' => $detailTahun,
            'error' => $error,
            'jumlahPemeriksaan' => \App\Models\PemeriksaanKas::count(),
        ]);
    }
}
