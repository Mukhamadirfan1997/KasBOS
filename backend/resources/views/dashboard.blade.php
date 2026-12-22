@extends('layouts.app')

@section('title', 'Dashboard')
@section('subtitle', 'Ringkasan data ARKAS dan laporan Anda')

@section('actions')
    <a href="{{ route('k7b.index') }}" class="btn">Buka K7B</a>
    <a href="{{ route('k7c.index') }}" class="btn btn-ghost">Buat K7C</a>
@endsection

@section('content')
    @if ($error)
        <div class="alert alert-danger">
            <strong>Data ARKAS belum dapat diakses.</strong><br>
            {{ $error }}<br>
            Pastikan aplikasi ARKAS sudah terpasang dan berjalan di komputer ini, lalu coba lagi.
        </div>
    @endif

    @if ($sekolah)
        <div class="grid grid-4" style="margin-bottom:18px;">
            <div class="stat">
                <div class="stat-label">Sekolah</div>
                <div class="stat-value" style="font-size:16px;">{{ $sekolah['nama'] }}</div>
                <div class="text-muted" style="font-size:12px;margin-top:4px;">NPSN {{ $sekolah['npsn'] }}</div>
            </div>
            <div class="stat">
                <div class="stat-label">Tahun tersedia</div>
                <div class="stat-value primary">{{ count($tahunList) }}</div>
                <div class="text-muted" style="font-size:12px;margin-top:4px;">{{ implode(', ', array_slice($tahunList, 0, 4)) }}</div>
            </div>
            <div class="stat">
                <div class="stat-label">Laporan K7C tersimpan</div>
                <div class="stat-value">{{ $jumlahPemeriksaan }}</div>
                <div class="text-muted" style="font-size:12px;margin-top:4px;"><a href="{{ route('k7c.riwayat') }}">Lihat riwayat &rarr;</a></div>
            </div>
            <div class="stat">
                <div class="stat-label">Status ARKAS</div>
                <div class="stat-value {{ $error ? 'danger' : 'success' }}" style="font-size:16px;">
                    <span class="avatar-dot {{ $error ? 'bad' : 'ok' }}"></span>{{ $error ? 'Belum tersambung' : 'Tersambung' }}
                </div>
                <div class="text-muted" style="font-size:12px;margin-top:4px;">Data ARKAS tidak diubah</div>
            </div>
        </div>

        <div class="card">
            <h2 class="card-title">Panduan Singkat Penggunaan</h2>
            <p class="card-sub">Tiga langkah mudah membuat laporan BOS K7B dan K7C. Seluruh data mengikuti catatan ARKAS dan tidak mengubah data apa pun.</p>
            <div class="guide-grid">
                <div class="guide-step">
                    <div class="guide-num">1</div>
                    <div class="guide-title">K7B — Register Penutupan Kas</div>
                    <div class="guide-desc">Pilih tahun, sumber dana, dan rentang bulan. Aplikasi menyusun saldo, penerimaan, dan pengeluaran berdasarkan data ARKAS, lalu menyiapkan formulir <strong>BOS-K7b</strong> untuk dicetak.</div>
                    <a href="{{ route('k7b.index') }}" class="btn btn-sm" style="margin-top:8px;">Buka K7B</a>
                </div>
                <div class="guide-step">
                    <div class="guide-num">2</div>
                    <div class="guide-title">K7C — Berita Acara Pemeriksaan Kas</div>
                    <div class="guide-desc">Cukup lengkapi rincian uang fisik <strong>sekali di K7B</strong>. K7C otomatis mengikuti hasil K7B (tanpa input dua kali), tinggal konfirmasi tanggal lalu cetak PDF <strong>BOS-K7c</strong>.</div>
                    <a href="{{ route('k7c.index') }}" class="btn btn-sm btn-ghost" style="margin-top:8px;">Buat K7C</a>
                </div>
                <div class="guide-step">
                    <div class="guide-num">3</div>
                    <div class="guide-title">Cetak &amp; Pengaturan</div>
                    <div class="guide-desc">Pilih ukuran kertas <strong>A4, F4, atau Letter</strong> saat mencetak. Atur nama penanda tangan, logo, dan ukuran kertas default di Pengaturan.</div>
                    <a href="{{ route('pengaturan.index') }}" class="btn btn-sm btn-ghost" style="margin-top:8px;">Buka Pengaturan</a>
                </div>
            </div>
        </div>

        <div class="card">
            <h2 class="card-title">Data ARKAS yang Tersedia</h2>
            <p class="card-sub">Daftar tahun anggaran dan sumber dana yang sudah memiliki data tutup buku.</p>

            @forelse ($detailTahun as $tahun => $sumberList)
                <div class="section-label">Tahun {{ $tahun }}</div>
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr>
                                <th>Sumber Dana</th>
                                <th class="num">Bulan tersedia</th>
                                <th class="num">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach ($sumberList as $sumber)
                            <tr>
                                <td>{{ $sumber['nama_sumber_dana'] }}</td>
                                <td class="num">{{ $sumber['jumlah_bulan'] }} bulan</td>
                                <td class="num">
                                    <div class="actions" style="justify-content:flex-end;">
                                        <a class="btn btn-sm" href="{{ route('k7b.index', ['tahun' => $tahun, 'id_anggaran' => $sumber['id_anggaran']]) }}">K7B</a>
                                        <a class="btn btn-sm btn-ghost" href="{{ route('k7c.index', ['tahun' => $tahun, 'id_anggaran' => $sumber['id_anggaran']]) }}">K7C</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @empty
                <div class="alert alert-warning" style="margin-bottom:0;">Belum ada data tutup buku yang dapat ditampilkan.</div>
            @endforelse
        </div>
    @endif
@endsection
