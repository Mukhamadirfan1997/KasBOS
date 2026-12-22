<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\PenandatanganSk;
use App\Services\PengaturanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SkPenandatanganTest extends TestCase
{
    use RefreshDatabase;

    private function riwayat(string $jenis, string $nama, string $nomor, string $mulai, ?string $sampai = null, ?string $nip = null): PenandatanganSk
    {
        return app(PengaturanService::class)->simpanSk([
            'jenis' => $jenis,
            'nama' => $nama,
            'nip' => $nip ?? ($jenis === 'kepala' ? '197103122000122003' : '198606232019032003'),
            'nomor_sk' => $nomor,
            'tanggal_sk' => $mulai,
            'berlaku_mulai' => $mulai,
            'berlaku_sampai' => $sampai,
        ]);
    }

    public function test_sk_dipilih_berdasarkan_tanggal_dan_sk_lama_ditutup_otomatis(): void
    {
        $service = app(PengaturanService::class);

        $eka2023 = $this->riwayat('bendahara', 'EKA YUNITA, S.Pd', 'SK-2023', '2023-12-05');
        $this->assertNull($eka2023->berlaku_sampai);

        $saifur2024 = $this->riwayat('bendahara', 'Saifur Rizal, S.Pd', 'SK-2024', '2024-01-01');
        $this->assertSame('2023-12-31', $eka2023->fresh()->berlaku_sampai->format('Y-m-d'));
        $this->assertNull($saifur2024->fresh()->berlaku_sampai);
        $this->assertSame('SK-2024', $service->skUntuk('bendahara', '2024-06-01')['nomor_sk']);
        $this->assertSame('SK-2024', $service->skUntuk('bendahara', '2024-12-31')['nomor_sk']);

        $eka2025 = $this->riwayat('bendahara', 'EKA YUNITA, S.Pd', 'SK-2025', '2025-01-01');
        $this->assertSame('2024-12-31', $saifur2024->fresh()->berlaku_sampai->format('Y-m-d'));
        $this->assertNull($eka2025->fresh()->berlaku_sampai);
        $this->assertSame('SK-2025', $service->skUntuk('bendahara', '2025-06-01')['nomor_sk']);
        $this->assertSame('SK-2025', $service->skUntuk('bendahara', '2026-01-31')['nomor_sk']);
    }

    public function test_sk_historis_terbatas_tidak_menutup_sk_yang_masih_berjalan(): void
    {
        $service = app(PengaturanService::class);
        $berjalan = $this->riwayat('bendahara', 'EKA YUNITA, S.Pd', 'SK-2026', '2026-01-01');
        $historis = $this->riwayat('bendahara', 'Saifur Rizal, S.Pd', 'SK-2024', '2024-01-01', '2024-12-31', '198405292019031003');

        $this->assertNull($berjalan->fresh()->berlaku_sampai);
        $this->assertSame('2024-12-31', $historis->fresh()->berlaku_sampai->format('Y-m-d'));
        $this->assertSame('SK-2024', $service->skUntuk('bendahara', '2024-06-01')['nomor_sk']);
        $this->assertSame('SK-2026', $service->skUntuk('bendahara', '2026-06-01')['nomor_sk']);
    }

    public function test_deteksi_semua_periode_arkas_menemukan_bendahara_berganti(): void
    {
        $service = app(PengaturanService::class);
        $this->riwayat('kepala', 'SRI LESTARI, S.Pd', 'SK-KEPALA-2021', '2021-08-26');
        $this->riwayat('bendahara', 'EKA YUNITA, S.Pd', 'SK-BENDAHARA-2023', '2023-12-05');

        $daftar = [
            [
                'id_penjab' => 'p2024', 'tahun' => 2024, 'tanggal_mulai' => '2024-01-01', 'tanggal_selesai' => '2024-12-31',
                'ks' => 'Sri Lestari.SPd', 'nip_ks' => '197103122000122003',
                'bendahara' => 'Saifur Rizal,SPd', 'nip_bendahara' => '198405292019031003',
            ],
            [
                'id_penjab' => 'p2025', 'tahun' => 2025, 'tanggal_mulai' => '2025-01-01', 'tanggal_selesai' => '2025-12-31',
                'ks' => 'SRI LESTARI,S.Pd', 'nip_ks' => '197103122000122003',
                'bendahara' => 'EKA YUNITA, S.Pd', 'nip_bendahara' => '198606232019032003',
            ],
            [
                'id_penjab' => 'p2026', 'tahun' => 2026, 'tanggal_mulai' => '2026-01-01', 'tanggal_selesai' => '2026-12-31',
                'ks' => 'SRI LESTARI,S.Pd', 'nip_ks' => '197103122000122003',
                'bendahara' => 'EKA YUNITA,S.Pd', 'nip_bendahara' => '198606232019032003',
            ],
        ];

        $perubahan = $service->deteksiSemuaPerubahanPenandatangan($daftar);

        $this->assertCount(1, $perubahan);
        $this->assertSame('bendahara', $perubahan[0]['jenis']);
        $this->assertSame('Bendahara', $perubahan[0]['label']);
        $this->assertSame('Saifur Rizal,SPd', $perubahan[0]['arkas_nama']);
        $this->assertSame(2024, $perubahan[0]['tahun']);
        $this->assertSame('p2024', $perubahan[0]['id_penjab']);
        $this->assertSame('EKA YUNITA, S.Pd', $perubahan[0]['sk_nama']);
        $this->assertSame('SK-BENDAHARA-2023', $perubahan[0]['sk_nomor']);
    }

    public function test_deteksi_per_periode_k7c_2024_dan_setelah_sk_baru_ditambah(): void
    {
        $service = app(PengaturanService::class);
        $this->riwayat('kepala', 'SRI LESTARI, S.Pd', 'SK-KEPALA-2021', '2021-08-26');
        $this->riwayat('bendahara', 'EKA YUNITA, S.Pd', 'SK-BENDAHARA-2023', '2023-12-05');

        $arkas2024 = [
            'id_penjab' => 'p2024', 'tahun' => 2024, 'tanggal_mulai' => '2024-01-01', 'tanggal_selesai' => '2024-12-31',
            'ks' => 'SRI LESTARI,S.Pd', 'nip_ks' => '197103122000122003',
            'bendahara' => 'Saifur Rizal,SPd', 'nip_bendahara' => '198405292019031003',
        ];

        $perubahan = $service->deteksiPerubahanPenandatangan($arkas2024, '2024-01-31');
        $this->assertArrayHasKey('bendahara', $perubahan);
        $this->assertArrayNotHasKey('kepala', $perubahan);

        $this->riwayat('bendahara', 'Saifur Rizal, S.Pd', 'SK-BENDAHARA-2024', '2024-01-01', null, '198405292019031003');
        $this->assertSame([], $service->deteksiPerubahanPenandatangan($arkas2024, '2024-01-31'));
        $this->assertSame('SK-BENDAHARA-2024', $service->skUntuk('bendahara', '2024-01-31')['nomor_sk']);
        $this->assertSame('SK-BENDAHARA-2024', $service->skUntuk('bendahara', '2024-12-31')['nomor_sk']);
    }

    public function test_riwayat_awal_dibuat_dari_pengaturan_dan_penjab_arkas(): void
    {
        $service = app(PengaturanService::class);
        AppSetting::set('sk_bendahara_nomor', 'SK-LAMA-2023', 'string');
        AppSetting::set('sk_bendahara_tanggal', '2023-12-05', 'string');

        $service->pastikanRiwayatAwal([
            'id_penjab' => 'p2026', 'tahun' => 2026,
            'ks' => 'SRI LESTARI,S.Pd', 'nip_ks' => '197103122000122003',
            'bendahara' => 'EKA YUNITA,S.Pd', 'nip_bendahara' => '198606232019032003',
            'tanggal_mulai' => '2026-01-01', 'tanggal_selesai' => '2026-12-31',
        ]);

        $bendahara = PenandatanganSk::where('jenis', 'bendahara')->firstOrFail();
        $this->assertSame('EKA YUNITA,S.Pd', $bendahara->nama);
        $this->assertSame('SK-LAMA-2023', $bendahara->nomor_sk);
        $this->assertSame('2023-12-05', $bendahara->berlaku_mulai->format('Y-m-d'));
        $this->assertSame('2023-12-05', $bendahara->tanggal_sk->format('Y-m-d'));
        $this->assertSame('2026-12-31', $bendahara->berlaku_sampai->format('Y-m-d'));
        $this->assertSame(1, PenandatanganSk::where('jenis', 'kepala')->count());
    }
}
