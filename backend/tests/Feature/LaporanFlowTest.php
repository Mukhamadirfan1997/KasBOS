<?php

namespace Tests\Feature;

use App\Models\K7bCatatan;
use App\Models\PemeriksaanKas;
use App\Models\User;
use App\Services\Arkas\ArkasDbIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Throwable;

/**
 * Uji alur aplikasi terhadap database ARKAS asli (hanya baca).
 * Test dilewati otomatis bila ARKAS tidak terpasang di mesin.
 */
class LaporanFlowTest extends TestCase
{
    use RefreshDatabase;

    private function arkasAvailable(): bool
    {
        try {
            app(ArkasDbIdentity::class)->current();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function loginFake(): User
    {
        $user = User::factory()->create(['email' => 'bendahara@example.test']);
        $ability = app(ArkasDbIdentity::class)->ability();

        $this->actingAs($user);
        session(['arkas.ability' => $ability]);

        return $user;
    }

    public function test_login_page_renders(): void
    {
        if (! $this->arkasAvailable()) {
            $this->markTestSkipped('ARKAS tidak terpasang.');
        }

        $this->get('/login')->assertOk()->assertSee('Email ARKAS');
        $this->get('/')->assertRedirect('/login');
    }

    public function test_login_menolak_akun_tidak_dikenal(): void
    {
        if (! $this->arkasAvailable()) {
            $this->markTestSkipped('ARKAS tidak terpasang.');
        }

        $this->post('/login', [
            'email' => 'tidak-ada@contoh.test',
            'password' => 'salah',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_sesi_ditolak_bila_ikatan_arkas_berubah(): void
    {
        if (! $this->arkasAvailable()) {
            $this->markTestSkipped('ARKAS tidak terpasang.');
        }

        $user = User::factory()->create();
        $this->actingAs($user);
        session(['arkas.ability' => 'arkas-db:tidak-cocok']);

        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_dashboard_dan_k7b_tampil(): void
    {
        if (! $this->arkasAvailable()) {
            $this->markTestSkipped('ARKAS tidak terpasang.');
        }

        $this->loginFake();

        $this->get('/dashboard')->assertOk()->assertSee('BOS Reguler');

        $response = $this->get('/k7b?tahun=2026');
        $response->assertOk()
            ->assertSee('Register Penutupan Kas')
            ->assertSee('Januari')
            ->assertSee('Desember')
            ->assertSeeInOrder([
                'Pencairan Dana BOS',
                'Tarik Tunai',
                'Saldo Bank',
                'Realisasi Belanja',
                'Kas Tunai',
                'Jumlah Pecahan',
                'Selisih',
                'Status',
            ])
            ->assertSee('Keterangan singkat:')
            ->assertSee('<td>1</td>', false)
            ->assertSee('<td>12</td>', false)
            ->assertSee('180.320.000')
            ->assertDontSee('188.061.545')
            ->assertSee('Belum diisi')
            ->assertSee('Periksa Pembaruan')
            ->assertSee('Keluar');
    }

    public function test_pilih_tahun_tidak_kembali_ke_tahun_sebelumnya(): void
    {
        if (! $this->arkasAvailable()) {
            $this->markTestSkipped('ARKAS tidak terpasang.');
        }

        $this->loginFake();

        // ID anggaran milik tahun lain tidak boleh menimpa tahun yang baru dipilih.
        $this->get('/k7b?tahun=2024&id_anggaran=xWItNR0KYUW9XCtaroWY1w&bulan_dari=1&bulan_sampai=12')
            ->assertOk()
            ->assertSee('Tahun 2024')
            ->assertDontSee('Tahun 2026');

        $this->get('/k7c?tahun=2024&id_anggaran=xWItNR0KYUW9XCtaroWY1w&bulan=12')
            ->assertOk()
            ->assertSee('Desember 2024')
            ->assertDontSee('Tahun 2026');
    }

    public function test_k7b_pdf_dan_catatan(): void
    {
        if (! $this->arkasAvailable()) {
            $this->markTestSkipped('ARKAS tidak terpasang.');
        }

        $this->loginFake();

        $pdf = $this->get('/k7b/cetak?tahun=2026&bulan_dari=1&bulan_sampai=3');
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));

        $this->post('/k7b/catatan', [
            'tahun' => 2026,
            'id_anggaran' => 'xWItNR0KYUW9XCtaroWY1w',
            'keterangan' => [1 => 'Catatan uji Januari'],
            'bulan_dari' => 1,
            'bulan_sampai' => 3,
        ])->assertRedirect();

        $this->assertSame('Catatan uji Januari', K7bCatatan::where('bulan', 1)->value('keterangan'));
    }

    public function test_form_k7b_penerimaan_memakai_saldo_berjalan(): void
    {
        if (! $this->arkasAvailable()) {
            $this->markTestSkipped('ARKAS tidak terpasang.');
        }

        $service = app(\App\Services\PenutupanKasService::class);

        // Desember 2024: tidak ada pencairan baru, pengeluaran ditutup dari saldo awal.
        $des = $service->build('Yk1e7V0k8Ua-y2tSJNvVIA', 2024, 12);
        $this->assertNotNull($des);
        $this->assertEqualsWithDelta(16455000, $des['penerimaan'], 0.01);
        $this->assertEqualsWithDelta(16455000, $des['pengeluaran'], 0.01);
        $this->assertEqualsWithDelta(0, $des['penerimaan'] - $des['pengeluaran'], 0.01);
        $this->assertEqualsWithDelta($des['saldo_buku'], $des['penerimaan'] - $des['pengeluaran'], 0.01);

        // Januari 2026: saldo awal + pencairan, dikurangi belanja = saldo akhir.
        $jan = $service->build('xWItNR0KYUW9XCtaroWY1w', 2026, 1);
        $this->assertNotNull($jan);
        $this->assertEqualsWithDelta(90160000, $jan['penerimaan'], 0.01);
        $this->assertEqualsWithDelta(9315000, $jan['pengeluaran'], 0.01);
        $this->assertEqualsWithDelta($jan['saldo_buku'], $jan['penerimaan'] - $jan['pengeluaran'], 0.01);
    }

    public function test_k7b_selisih_pecahan_rupiah_dianggap_nol(): void
    {
        $service = app(\App\Services\PenutupanKasService::class);

        $this->assertSame(
            'Tidak ada perbedaan antara Saldo Buku dan Saldo Kas.',
            $service->autoPenjelasan(0.4)
        );
        $this->assertSame(
            'Tidak ada perbedaan antara Saldo Buku dan Saldo Kas.',
            $service->autoPenjelasan(0.99)
        );
        $this->assertStringContainsString('Terdapat perbedaan', $service->autoPenjelasan(1.0));
        $this->assertStringContainsString('Terdapat perbedaan', $service->autoPenjelasan(1.5));
    }

    public function test_k7c_store_pdf_dan_riwayat(): void
    {
        if (! $this->arkasAvailable()) {
            $this->markTestSkipped('ARKAS tidak terpasang.');
        }

        $user = $this->loginFake();

        $this->get('/k7c?tahun=2026&bulan=1')->assertOk()->assertSee('Berita Acara Pemeriksaan Kas');

        $response = $this->post('/k7c', [
            'tahun' => 2026,
            'id_anggaran' => 'xWItNR0KYUW9XCtaroWY1w',
            'bulan' => 1,
            'tanggal_pemeriksaan' => '2026-02-03',
            'tempat' => 'Ruang Bendahara',
            'dasar_saldo' => 'tunai',
            'keterangan' => 'Sesuai',
            'pecahan' => [
                'kertas-100000' => 14,
                'kertas-10000' => 5,
                'logam-1000' => 3,
                'logam-100' => 5,
            ],
        ]);

        $model = PemeriksaanKas::with('rincian')->firstOrFail();
        $response->assertRedirect(route('k7c.selesai', $model));
        $this->get(route('k7c.selesai', $model))->assertOk()->assertSee('Data pemeriksaan kas tersimpan')->assertSee('Buka PDF K7C');

        $this->assertSame($user->id, $model->user_id);
        $this->assertSame('1453500.00', (string) $model->saldo_tunai_buku);
        $this->assertSame('1453500.00', (string) $model->saldo_menurut_buku);
        $this->assertSame('1453500.00', (string) $model->jumlah_uang_fisik);
        $this->assertSame('0.00', (string) $model->selisih);
        $this->assertCount(4, $model->rincian);

        $pdf = $this->get(route('k7c.cetak', $model));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->get('/k7c/riwayat')->assertOk()->assertSee('BOS Reguler')->assertSee('Tunai');

        $this->get('/k7c?edit=' . $model->id . '&tahun=2026&id_anggaran=xWItNR0KYUW9XCtaroWY1w&bulan=1')
            ->assertOk()->assertSee('Perbarui &amp; Cetak PDF', false);
    }

    public function test_k7c_bank_tunai_dan_selisih(): void
    {
        if (! $this->arkasAvailable()) {
            $this->markTestSkipped('ARKAS tidak terpasang.');
        }

        $this->loginFake();

        $this->post('/k7c', [
            'tahun' => 2026,
            'id_anggaran' => 'xWItNR0KYUW9XCtaroWY1w',
            'bulan' => 1,
            'tanggal_pemeriksaan' => '2026-02-03',
            'dasar_saldo' => 'bank_tunai',
            'pecahan' => ['kertas-100000' => 10],
        ])->assertRedirect();

        $model = PemeriksaanKas::firstOrFail();
        // saldo bank 79.391.500 + tunai 1.453.500 = 80.845.000
        $this->assertSame('80845000.00', (string) $model->saldo_menurut_buku);
        $this->assertSame('1000000.00', (string) $model->jumlah_uang_fisik);
        $this->assertSame('-79845000.00', (string) $model->selisih);

        $pdf = $this->get(route('k7c.cetak', $model));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_pengaturan_tampil(): void
    {
        if (! $this->arkasAvailable()) {
            $this->markTestSkipped('ARKAS tidak terpasang.');
        }

        $this->loginFake();

        $this->get('/pengaturan')
            ->assertOk()
            ->assertSee('Area Pengembang')
            ->assertSee('Backup &amp; Pulihkan Data', false)
            ->assertSee('Diagnostik &amp; Ekspor Log', false)
            ->assertSee('Ekspor Log &amp; Diagnostik', false)
            ->assertDontSee('Diagnosa Koneksi ARKAS')
            ->assertDontSee((string) config('arkas.path'));

        $this->post('/pengaturan/pengembang/buka', ['dev_password' => 'sandi-salah'])->assertSessionHasErrors('dev_password');
        $this->get('/pengaturan')->assertDontSee('Diagnosa Koneksi ARKAS');

        $this->post('/pengaturan/pengembang/buka', ['dev_password' => config('arkas.dev_password')])->assertRedirect();
        $this->get('/pengaturan')->assertOk()->assertSee('Diagnosa Koneksi ARKAS');

        $this->post('/pengaturan/pengembang/kunci')->assertRedirect();
        $this->get('/pengaturan')->assertDontSee('Diagnosa Koneksi ARKAS');

        $this->post('/pengaturan', ['tempat_ttd' => 'Rejoso'])->assertRedirect('/pengaturan');
        $this->assertSame('Rejoso', \App\Models\AppSetting::get('tempat_ttd'));
    }

    public function test_k7c_mengikuti_isian_k7b_tanpa_input_ulang(): void
    {
        if (! $this->arkasAvailable()) {
            $this->markTestSkipped('ARKAS tidak terpasang.');
        }

        $this->loginFake();

        $this->post('/k7b/formulir', [
            'tahun' => 2026,
            'id_anggaran' => 'xWItNR0KYUW9XCtaroWY1w',
            'bulan' => 1,
            'bulan_dari' => 1,
            'bulan_sampai' => 1,
            'penjelasan_perbedaan' => 'Selisih uji dari K7B',
            'pecahan' => [
                'kertas-100000' => 10,
                'logam-500' => 2,
            ],
        ])->assertRedirect();

        $this->get('/k7c?tahun=2026&id_anggaran=xWItNR0KYUW9XCtaroWY1w&bulan=1')
            ->assertOk()
            ->assertSee('Ringkasan Hasil Isian K7B')
            ->assertSee('Rp 1.001.000');

        // Kirim K7C tanpa field pecahan sama sekali: harus memakai rincian K7B.
        $this->post('/k7c', [
            'tahun' => 2026,
            'id_anggaran' => 'xWItNR0KYUW9XCtaroWY1w',
            'bulan' => 1,
            'tanggal_pemeriksaan' => '2026-02-03',
            'dasar_saldo' => 'bank_tunai',
        ])->assertRedirect();

        $model = PemeriksaanKas::with('rincian')->firstOrFail();
        $this->assertSame('1001000.00', (string) $model->jumlah_uang_fisik);
        $this->assertCount(2, $model->rincian);

        $penutupan = \App\Models\K7bPenutupan::where('id_anggaran', 'xWItNR0KYUW9XCtaroWY1w')->where('bulan', 1)->firstOrFail();
        $this->assertSame(10, (int) $penutupan->pecahan['kertas-100000']);
        $this->assertSame('Selisih uji dari K7B', $penutupan->penjelasan_perbedaan);
    }
}
