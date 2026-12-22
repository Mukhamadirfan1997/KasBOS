@extends('layouts.app')

@section('title', 'K7C Tersimpan')
@section('subtitle', 'Berita Acara Pemeriksaan Kas berhasil disimpan')

@section('content')
    @php
        $pdfUrl = route('k7c.cetak', $p);
        $ukuranTerpilih = \App\Support\UkuranKertas::defaultKey();
    @endphp

    <div class="card" style="max-width:760px;">
        <h2 class="card-title"><span class="avatar-dot ok"></span>Data pemeriksaan kas tersimpan</h2>
        <p class="text-muted" style="margin-top:-4px;">
            {{ $p->nama_sumber_dana ?: 'Sumber dana' }} &middot;
            {{ config('k7b.nama_bulan')[$p->bulan] ?? $p->bulan }} {{ $p->tahun }} &middot;
            {{ \App\Support\Format::tanggalIndo($p->tanggal_pemeriksaan->format('Y-m-d')) }}
        </p>

        <div class="summary-box" style="margin-bottom:16px;">
            <div class="summary-line"><span>Saldo menurut buku</span><strong>{{ \App\Support\Format::rupiah($p->saldo_menurut_buku) }}</strong></div>
            <div class="summary-line"><span>Jumlah uang fisik</span><strong>{{ \App\Support\Format::rupiah($p->jumlah_uang_fisik) }}</strong></div>
            <div class="summary-line" style="border-top:1px dashed #cbd5e1;margin-top:6px;padding-top:8px;">
                <span><strong>{{ (float) $p->selisih < 0 ? 'Kekurangan' : ((float) $p->selisih > 0 ? 'Kelebihan' : 'Selisih') }}</strong></span>
                <strong class="{{ abs((float) $p->selisih) < 0.5 ? 'text-success' : 'text-danger' }}">{{ \App\Support\Format::rupiah(abs((float) $p->selisih)) }}</strong>
            </div>
        </div>

        <p style="font-size:13px;">
            PDF Berita Acara Pemeriksaan Kas dengan <strong>format resmi BOS-K7c</strong> akan terbuka di jendela baru.
            Pilih ukuran kertas terlebih dahulu, lalu dari penampil PDF Anda dapat langsung mencetak atau mengunduhnya.
        </p>

        <form method="GET" action="{{ route('k7c.cetak', $p) }}" target="_blank" class="print-bar" style="margin-top:0;">
            <div class="field" style="flex:0 0 260px;">
                <label class="field-label" for="k7c-ukuran-selesai">Ukuran kertas PDF</label>
                @include('partials.ukuran-kertas', ['selectId' => 'k7c-ukuran-selesai', 'selectedKey' => $ukuranTerpilih])
            </div>
            <button type="submit" class="btn">Buka PDF K7C</button>
            <button type="submit" name="download" value="1" class="btn btn-ghost">Unduh PDF</button>
        </form>

        <div class="form-actions" style="margin-top:14px;">
            <a href="{{ route('k7c.riwayat') }}" class="btn btn-ghost">Riwayat K7C</a>
            <a href="{{ route('k7c.index', ['tahun' => $p->tahun, 'id_anggaran' => $p->id_anggaran, 'bulan' => $p->bulan]) }}" class="btn btn-ghost">Buat Pemeriksaan Lain</a>
            <a href="{{ route('k7b.index', ['tahun' => $p->tahun, 'id_anggaran' => $p->id_anggaran, 'bulan_dari' => $p->bulan, 'bulan_sampai' => $p->bulan]) }}" class="btn btn-ghost">Lihat K7B Bulan Ini</a>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            var url = @json($pdfUrl);
            var saved = null;
            try { saved = window.localStorage.getItem('lapbos_ukuran_kertas'); } catch (e) {}
            if (saved) {
                url += (url.indexOf('?') === -1 ? '?' : '&') + 'ukuran=' + encodeURIComponent(saved);
            }
            window.open(url, '_blank');
        })();
    </script>
@endpush
