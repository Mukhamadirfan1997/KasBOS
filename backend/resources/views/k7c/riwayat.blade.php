@extends('layouts.app')

@section('title', 'Riwayat K7C')
@section('subtitle', 'Daftar berita acara pemeriksaan kas yang tersimpan di komputer ini')

@section('actions')
    <a href="{{ route('k7c.index') }}" class="btn">Buat K7C Baru</a>
@endsection

@section('content')
    <div class="help-box">
        <strong>Keterangan tabel:</strong>
        <strong>Saldo Buku</strong> = saldo bank + kas tunai menurut ARKAS.
        <strong>Uang Fisik</strong> = jumlah uang yang diisi di rincian K7B.
        <strong>Selisih</strong> = Uang Fisik &minus; Saldo Buku (Sesuai bila nol).
        Klik <strong>PDF</strong> untuk membuka / mencetak Berita Acara format resmi BOS-K7c.
    </div>

    <div class="card" style="padding:14px 20px;">
        <div class="print-bar" style="margin-top:0;padding-top:0;border-top:none;align-items:flex-end;">
            <div class="field" style="flex:0 0 260px;">
                <label class="field-label" for="k7c-ukuran-riwayat">Ukuran kertas untuk tombol PDF</label>
                @include('partials.ukuran-kertas', ['selectId' => 'k7c-ukuran-riwayat'])
            </div>
            <span class="form-hint" style="padding-bottom:8px;">Pilihan ukuran kertas dipakai untuk semua tombol PDF di bawah.</span>
        </div>
    </div>

    <div class="card card-flush">
        @if ($items->isEmpty())
            <div style="padding: 26px 20px;">
                <div class="alert alert-info" style="margin-bottom:0;">
                    Belum ada data pemeriksaan kas. <a href="{{ route('k7c.index') }}">Buat K7C pertama</a>.
                </div>
            </div>
        @else
            @php
                $totalRiwayat = $items->total();
                $jumlahCocok = $items->getCollection()->filter(fn ($i) => abs((float) $i->selisih) < 0.5)->count();
                $jumlahBeda = $items->getCollection()->filter(fn ($i) => abs((float) $i->selisih) >= 0.5)->count();
            @endphp

            <div class="grid grid-3" style="padding:16px 20px 4px;">
                <div class="stat">
                    <div class="stat-label">Total data K7C</div>
                    <div class="stat-value">{{ $totalRiwayat }}</div>
                    <div class="text-muted" style="font-size:11px;">pemeriksaan tersimpan</div>
                </div>
                <div class="stat">
                    <div class="stat-label">Sesuai (tidak ada selisih)</div>
                    <div class="stat-value text-success">{{ $jumlahCocok }}</div>
                    <div class="text-muted" style="font-size:11px;">pada halaman ini</div>
                </div>
                <div class="stat">
                    <div class="stat-label">Ada selisih</div>
                    <div class="stat-value {{ $jumlahBeda > 0 ? 'text-danger' : '' }}">{{ $jumlahBeda }}</div>
                    <div class="text-muted" style="font-size:11px;">pada halaman ini</div>
                </div>
            </div>

            <div class="table-wrap" style="padding-top:12px;">
                <table class="data riwayat-table">
                    <thead>
                        <tr>
                            <th style="width:38px;">No</th>
                            <th>Tanggal Pemeriksaan</th>
                            <th>Sumber Dana &amp; Periode</th>
                            <th class="num">Saldo Buku (BKU)</th>
                            <th class="num">Uang Fisik</th>
                            <th>Selisih</th>
                            <th class="num">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($items as $i => $item)
                        @php
                            $selisih = (float) $item->selisih;
                            $cocok = abs($selisih) < 0.5;
                        @endphp
                        <tr>
                            <td>{{ $items->firstItem() + $i }}</td>
                            <td class="nowrap">
                                <strong>{{ \App\Support\Format::tanggalIndo($item->tanggal_pemeriksaan->format('Y-m-d')) }}</strong>
                            </td>
                            <td>
                                <strong>{{ $item->nama_sumber_dana ?: '-' }}</strong>
                                <div class="text-muted" style="font-size:11.5px;">
                                    {{ config('k7b.nama_bulan')[$item->bulan] ?? $item->bulan }} {{ $item->tahun }}
                                    &middot; {{ $item->sekolah_nama }}
                                </div>
                            </td>
                            <td class="num">
                                {{ \App\Support\Format::rupiah($item->saldo_menurut_buku) }}
                                <div class="text-muted" style="font-size:11px;font-weight:400;">Bank + Tunai</div>
                            </td>
                            <td class="num">
                                {{ \App\Support\Format::rupiah($item->jumlah_uang_fisik) }}
                                <div class="text-muted" style="font-size:11px;font-weight:400;">uang kertas + logam</div>
                            </td>
                            <td class="nowrap">
                                @if ($cocok)
                                    <span class="badge badge-success">Sesuai</span>
                                    <div class="text-muted" style="font-size:11px;margin-top:2px;">tidak ada selisih</div>
                                @elseif ($selisih > 0)
                                    <span class="badge badge-warning">Lebih</span>
                                    <div class="text-danger" style="font-size:11.5px;font-weight:700;margin-top:2px;">
                                        {{ \App\Support\Format::rupiah($selisih) }}
                                    </div>
                                @else
                                    <span class="badge badge-danger">Kurang</span>
                                    <div class="text-danger" style="font-size:11.5px;font-weight:700;margin-top:2px;">
                                        {{ \App\Support\Format::rupiah(abs($selisih)) }}
                                    </div>
                                @endif
                            </td>
                            <td class="num">
                                <div class="actions" style="justify-content:flex-end;">
                                    <a class="btn btn-sm" href="{{ route('k7c.cetak', $item) }}" target="_blank" data-ukuran-link>PDF</a>
                                    <a class="btn btn-sm btn-ghost" href="{{ route('k7c.index', ['edit' => $item->id, 'tahun' => $item->tahun, 'id_anggaran' => $item->id_anggaran, 'bulan' => $item->bulan]) }}">Edit</a>
                                    <form method="POST" action="{{ route('k7c.destroy', $item) }}" data-confirm="Hapus data pemeriksaan kas tanggal {{ $item->tanggal_pemeriksaan->format('d-m-Y') }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div style="padding: 12px 20px;">
                {{ $items->links() }}
            </div>
        @endif
    </div>
@endsection
