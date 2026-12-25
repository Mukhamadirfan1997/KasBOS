@extends('layouts.app')

@section('title', 'K7C — Berita Acara Pemeriksaan Kas')
@section('subtitle', 'Otomatis mengikuti hasil isian K7B — tanpa input pecahan dua kali')

@section('content')
    @if ($error)
        <div class="alert alert-danger">{{ $error }}</div>
    @endif

    <div class="help-box">
        <strong>Petunjuk singkat:</strong>
        K7C <strong>terhubung dengan K7B</strong>. Pilih tahun, sumber dana, dan bulan tutup buku &rarr; periksa ringkasan
        hasil isian K7B (tanggal, saldo, dan rincian uang fisik) &rarr; klik <em>Simpan &amp; Cetak PDF</em>.
        Rincian uang fisik cukup diisi <strong>sekali di K7B</strong>, K7C otomatis memakainya.
    </div>

    <div class="card">
        <h2 class="card-title">1. Pilih Tahun dan Sumber Dana</h2>
        <form method="GET" action="{{ route('k7c.index') }}">
            <div class="form-row">
                <div class="field" style="flex:0 0 130px;">
                    <label class="field-label" for="tahun">Tahun</label>
                    <select name="tahun" id="tahun" class="form-control" data-auto-submit>
                        @foreach ($tahunList as $th)
                            <option value="{{ $th }}" @selected($th == $tahun)>{{ $th }}</option>
                        @endforeach
                        @if (empty($tahunList))
                            <option value="{{ $tahun }}">{{ $tahun }}</option>
                        @endif
                    </select>
                </div>
                <div class="field" style="flex:1 1 260px;">
                    <label class="field-label" for="id_anggaran">Sumber Dana</label>
                    <select name="id_anggaran" id="id_anggaran" class="form-control" data-auto-submit>
                        @foreach ($sumberList as $sumber)
                            <option value="{{ $sumber['id_anggaran'] }}" @selected($sumber['id_anggaran'] === $idAnggaran)>
                                {{ $sumber['nama_sumber_dana'] }}
                            </option>
                        @endforeach
                        @if (empty($sumberList))
                            <option value="">— tidak ada data —</option>
                        @endif
                    </select>
                </div>
                <div class="field" style="flex:0 0 170px;">
                    <label class="field-label" for="bulan">Bulan tutup buku</label>
                    <select name="bulan" id="bulan" class="form-control" data-auto-submit>
                        @foreach ($bulanList as $bln)
                            <option value="{{ $bln }}" @selected($bln == $bulan)>{{ config('k7b.nama_bulan')[$bln] }}</option>
                        @endforeach
                        @if (empty($bulanList))
                            <option value="">—</option>
                        @endif
                    </select>
                </div>
                <div class="field" style="flex:0 0 auto;">
                    <button type="submit" class="btn btn-ghost">Tampilkan</button>
                </div>
            </div>
        </form>
    </div>

    @if (! $error && $anggaran && $saldo)
        @if (! empty($perubahan_penandatangan))
            <div class="alert alert-warning">
                <strong>Ada perbedaan data penanda tangan.</strong>
                Data penanda tangan pada ARKAS berbeda dengan SK yang berlaku untuk periode laporan ini:
                <ul style="margin:6px 0 4px 18px;">
                    @foreach ($perubahan_penandatangan as $p)
                        <li style="margin-bottom:6px;">
                            <strong>{{ $p['label'] }}</strong>:
                            ARKAS mencatat <strong>{{ $p['arkas_nama'] ?: '-' }}</strong>
                            @if ($p['arkas_nip'] !== '') (NIP {{ $p['arkas_nip'] }}) @endif
                            @if ($p['arkas_mulai'] !== '') mulai {{ \App\Support\Format::tanggalIndo($p['arkas_mulai']) }} @endif
                            @if ($p['arkas_selesai'] !== '') s.d. {{ \App\Support\Format::tanggalIndo($p['arkas_selesai']) }} @endif,
                            sedangkan SK yang berlaku tercatat untuk <strong>{{ $p['sk_nama'] }}</strong>
                            @if ($p['sk_nomor'] !== '') (No. {{ $p['sk_nomor'] }}) @endif.
                            @if ($p['id_penjab'] !== '')
                                <a href="{{ route('pengaturan.index', ['sk_jenis' => $p['jenis'], 'sk_penjab' => $p['id_penjab']]) }}#form-sk"
                                   class="btn btn-sm" style="margin-left:6px;">Isi SK {{ $p['arkas_nama'] ?: $p['label'] }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
                Tambahkan SK baru di <a href="{{ route('pengaturan.index') }}#riwayat-sk">Pengaturan &rarr; Riwayat SK</a>
                agar K7C ini dan bulan berikutnya memakai nomor SK yang sesuai. K7C lama tetap memakai SK yang tersimpan di laporannya.
            </div>
        @endif
        @if (! $k7b)
            <div class="alert alert-info">
                Data penutupan kas K7B untuk bulan ini belum tersedia.
                <a href="{{ route('k7b.index', ['tahun' => $tahun, 'id_anggaran' => $idAnggaran, 'bulan_dari' => $bulan, 'bulan_sampai' => $bulan]) }}">Buka K7B</a>
            </div>
        @else
            @php
                $bulanNama = config('k7b.nama_bulan')[$bulan] ?? $bulan;
                $bisaSimpan = $k7b['punya_rincian'] || $existing !== null;
                $pdfFilters = ['tahun' => $tahun, 'id_anggaran' => $idAnggaran, 'bulan_dari' => $bulan, 'bulan_sampai' => $bulan];
                $tanggalForm = old('tanggal_pemeriksaan', $existing ? $existing->tanggal_pemeriksaan->format('Y-m-d') : $k7b['tanggal_penutupan']);
                $ketForm = old('keterangan', $existing->keterangan ?? $k7b['penjelasan']);
                $kepalaNama = old('ttd_kepala_nama', $existing->nama_kepala_sekolah ?? $k7b['nama_kepala'] ?? '');
                $kepalaNip = old('ttd_kepala_nip', $existing->nip_kepala_sekolah ?? $k7b['nip_kepala'] ?? '');
                $bendaharaNama = old('ttd_bendahara_nama', $existing->nama_bendahara ?? $k7b['nama_pemegang_kas'] ?? '');
                $bendaharaNip = old('ttd_bendahara_nip', $existing->nip_bendahara ?? $k7b['nip_bendahara'] ?? '');
                $skKepalaNomor = old('sk_kepala_nomor', $existing->sk_kepala_nomor ?? $sk_efektif['kepala']['nomor_sk'] ?? $sk['sk_kepala_nomor'] ?? '');
                $skKepalaTanggal = old('sk_kepala_tanggal', $existing?->sk_kepala_tanggal?->format('Y-m-d') ?? $sk_efektif['kepala']['tanggal_sk'] ?? $sk['sk_kepala_tanggal'] ?? '');
                $skBendaharaNomor = old('sk_bendahara_nomor', $existing->sk_bendahara_nomor ?? $sk_efektif['bendahara']['nomor_sk'] ?? $sk['sk_bendahara_nomor'] ?? '');
                $skBendaharaTanggal = old('sk_bendahara_tanggal', $existing?->sk_bendahara_tanggal?->format('Y-m-d') ?? $sk_efektif['bendahara']['tanggal_sk'] ?? $sk['sk_bendahara_tanggal'] ?? '');
            @endphp

            <div class="card">
                <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-start;justify-content:space-between;">
                    <div>
                        <h2 class="card-title">2. Ringkasan Hasil Isian K7B — {{ $bulanNama }} {{ $tahun }}</h2>
                        <p class="card-sub" style="margin-bottom:10px;">
                            {{ $anggaran['nama_sumber_dana'] }} &middot; Data mengikuti isian formulir K7B bulan ini.
                        </p>
                    </div>
                    <a href="{{ route('k7b.index', $pdfFilters) }}" class="btn btn-ghost">Buka / Ubah Formulir K7B</a>
                </div>

                @if (! $k7b['punya_rincian'])
                    <div class="alert alert-warning" style="margin-bottom:14px;">
                        <strong>Rincian uang fisik belum diisi di K7B.</strong>
                        Buka formulir K7B di atas, isi jumlah lembar/keping uang fisik yang ada di brankas, klik
                        <strong>Simpan Rincian Formulir</strong>, lalu kembali ke halaman ini. Rincian tidak perlu diisi ulang di K7C.
                    </div>
                @elseif (! $k7b['tersimpan'])
                    <div class="alert alert-info" style="margin-bottom:14px;">
                        Rincian mengikuti data pemeriksaan K7C sebelumnya. Buka K7B bila ingin memeriksa atau mengubahnya.
                    </div>
                @endif

                <div class="grid grid-2" style="margin-bottom:14px;">
                    <div class="summary-box">
                        <div class="summary-line"><span>Tanggal penutupan kas (K7B)</span><strong>{{ $k7b['tanggal_penutupan_teks'] }}</strong></div>
                        <div class="summary-line"><span>Tanggal penutupan kas yang lalu</span><strong>{{ $k7b['tanggal_lalu_teks'] }}</strong></div>
                        <div class="summary-line"><span>Saldo Bank</span><strong>{{ \App\Support\Format::rupiah($k7b['bank']) }}</strong></div>
                        <div class="summary-line"><span>Saldo tunai menurut buku</span><strong>{{ \App\Support\Format::rupiah($k7b['saldo_tunai_buku']) }}</strong></div>
                    </div>
                    <div class="summary-box">
                        <div class="summary-line"><span>a) Uang fisik (kertas + logam)</span><strong>{{ \App\Support\Format::rupiah($k7b['sub_kertas'] + $k7b['sub_logam']) }}</strong></div>
                        <div class="summary-line"><span>b) Saldo Bank</span><strong>{{ \App\Support\Format::rupiah($k7b['bank']) }}</strong></div>
                        <div class="summary-line" style="border-top:1px dashed #cbd5e1;margin-top:6px;padding-top:8px;">
                            <span><strong>Jumlah Kas (K7C)</strong></span>
                            <strong>{{ \App\Support\Format::rupiah($k7b['saldo_kas']) }}</strong>
                        </div>
                        <div class="summary-line">
                            <span><strong>Saldo menurut buku (bank + tunai)</strong></span>
                            <strong>{{ \App\Support\Format::rupiah($k7b['saldo_buku']) }}</strong>
                        </div>
                        <div class="summary-line">
                            <span><strong>Perbedaan (A − B)</strong></span>
                            <strong class="{{ abs($k7b['perbedaan']) < 1 ? 'text-success' : 'text-danger' }}">{{ \App\Support\Format::rupiah($k7b['perbedaan']) }}</strong>
                        </div>
                    </div>
                </div>

                <div class="section-label">Rincian Uang Fisik dari K7B (tidak diubah di sini)</div>
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr>
                                <th>Jenis</th>
                                <th class="num">Pecahan</th>
                                <th class="num">Jumlah Lembar / Keping</th>
                                <th class="num">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (array_merge($k7b['kertas'], $k7b['logam']) as $item)
                                @if ($item['jumlah'] > 0)
                                    <tr>
                                        <td>{{ $item['jenis'] === 'kertas' ? 'Lembaran Uang Kertas' : 'Keping Uang Logam' }}</td>
                                        <td class="num">Rp {{ \App\Support\Format::angka($item['nilai']) }}</td>
                                        <td class="num">{{ $item['jumlah'] }} {{ $item['jenis'] === 'kertas' ? 'lembar' : 'keping' }}</td>
                                        <td class="num">{{ \App\Support\Format::rupiah($item['subtotal']) }}</td>
                                    </tr>
                                @endif
                            @endforeach
                            <tr>
                                <td>Saldo Bank</td>
                                <td class="num"></td>
                                <td class="num"></td>
                                <td class="num">{{ \App\Support\Format::rupiah($k7b['bank']) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3">Jumlah (fisik + bank)</td>
                                <td class="num">{{ \App\Support\Format::rupiah($k7b['saldo_kas']) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                @if (! $k7b['punya_rincian'])
                    <div class="form-actions">
                        <a href="{{ route('k7b.index', $pdfFilters) }}" class="btn">Isi Rincian di K7B</a>
                        @if ($existing)
                            <span class="text-muted" style="font-size:12px;">Anda tetap dapat memperbarui data K7C yang sudah ada.</span>
                        @endif
                    </div>
                @endif
            </div>

            @if ($bisaSimpan)
                <form method="POST" action="{{ route('k7c.store') }}" id="k7c-form">
                    @csrf
                    <input type="hidden" name="tahun" value="{{ $anggaran['tahun_anggaran'] }}">
                    <input type="hidden" name="id_anggaran" value="{{ $anggaran['id_anggaran'] }}">
                    <input type="hidden" name="bulan" value="{{ $bulan }}">
                    <input type="hidden" name="dasar_saldo" value="bank_tunai">
                    @if ($existing)
                        <input type="hidden" name="pemeriksaan_id" value="{{ $existing->id }}">
                    @endif

                    <div class="card">
                        <h2 class="card-title">3. Konfirmasi &amp; Cetak K7C</h2>
                        <p class="card-sub">
                            Tanggal dan saldo sudah mengikuti K7B. Anda hanya perlu memastikan tanggal pemeriksaan,
                            lalu simpan dan PDF akan terbuka otomatis.
                        </p>
                        <div class="form-row">
                            <div class="field" style="flex:0 0 220px;">
                                <label class="field-label" for="tanggal_pemeriksaan">Tanggal pemeriksaan kas</label>
                                <input type="date" id="tanggal_pemeriksaan" name="tanggal_pemeriksaan" class="form-control" value="{{ $tanggalForm }}" required>
                            </div>
                            <div class="field" style="flex:1 1 260px;">
                                <label class="field-label" for="tempat">Tempat pemeriksaan (opsional)</label>
                                <input type="text" id="tempat" name="tempat" class="form-control" maxlength="150"
                                       value="{{ old('tempat', $existing->tempat ?? '') }}" placeholder="Contoh: Ruang Bendahara {{ $sekolah['nama'] ?? '' }}">
                            </div>
                        </div>
                        <div style="margin-top:12px;">
                            <label class="field-label" for="keterangan">Penjelasan perbedaan / keterangan (opsional)</label>
                            <textarea id="keterangan" name="keterangan" class="form-control" maxlength="2000"
                                      placeholder="Terisi otomatis dari penjelasan K7B; boleh disesuaikan">{{ $ketForm }}</textarea>
                        </div>

                        <details style="margin-top:12px;">
                            <summary style="cursor:pointer;font-weight:600;color:#334155;">Ubah penanda tangan &amp; nomor SK (opsional — otomatis dari Pengaturan)</summary>
                            <div class="form-row" style="margin-top:10px;">
                                <div class="field" style="flex:1 1 320px;">
                                    <label class="field-label">No. SK Kepala Sekolah</label>
                                    <input type="text" name="sk_kepala_nomor" class="form-control" maxlength="120" value="{{ $skKepalaNomor }}" placeholder="Contoh: 821.2/421/424.103/2021">
                                </div>
                                <div class="field" style="flex:0 0 190px;">
                                    <label class="field-label">Tanggal SK Kepala Sekolah</label>
                                    <input type="date" name="sk_kepala_tanggal" class="form-control" value="{{ $skKepalaTanggal }}">
                                </div>
                            </div>
                            <div class="form-row" style="margin-top:10px;">
                                <div class="field" style="flex:1 1 320px;">
                                    <label class="field-label">No. SK Bendahara</label>
                                    <input type="text" name="sk_bendahara_nomor" class="form-control" maxlength="120" value="{{ $skBendaharaNomor }}" placeholder="Contoh: 420/07/HK/424.031/2023">
                                </div>
                                <div class="field" style="flex:0 0 190px;">
                                    <label class="field-label">Tanggal SK Bendahara</label>
                                    <input type="date" name="sk_bendahara_tanggal" class="form-control" value="{{ $skBendaharaTanggal }}">
                                </div>
                            </div>
                            <div class="form-row" style="margin-top:10px;">
                                <div class="field">
                                    <label class="field-label">Nama Kepala Sekolah</label>
                                    <input type="text" name="ttd_kepala_nama" class="form-control" value="{{ $kepalaNama }}">
                                </div>
                                <div class="field" style="flex:0 0 180px;">
                                    <label class="field-label">NIP Kepala Sekolah</label>
                                    <input type="text" name="ttd_kepala_nip" class="form-control" value="{{ $kepalaNip }}">
                                </div>
                            </div>
                            <div class="form-row" style="margin-top:10px;">
                                <div class="field">
                                    <label class="field-label">Nama Bendahara</label>
                                    <input type="text" name="ttd_bendahara_nama" class="form-control" value="{{ $bendaharaNama }}">
                                </div>
                                <div class="field" style="flex:0 0 180px;">
                                    <label class="field-label">NIP Bendahara</label>
                                    <input type="text" name="ttd_bendahara_nip" class="form-control" value="{{ $bendaharaNip }}">
                                </div>
                                <div class="form-hint" style="margin-top:8px;flex-basis:100%;">
                                    SK otomatis dipilih dari Riwayat SK berdasarkan tanggal tutup kas K7B
                                    ({{ $k7b['tanggal_penutupan_teks'] }}).
                                    @if (empty($sk_efektif['kepala']['nomor_sk']) && empty($sk['sk_kepala_nomor']))
                                        Nomor SK belum diatur; isi di sini atau atur sekali di
                                        <a href="{{ route('pengaturan.index') }}#riwayat-sk">Pengaturan &rarr; Riwayat SK</a>.
                                    @endif
                                </div>
                            </div>
                        </details>

                        <div class="form-actions">
                            <button type="submit" class="btn">{{ $existing ? 'Perbarui & Cetak PDF' : 'Simpan & Cetak PDF' }}</button>
                            @if ($existing)
                                <a href="{{ route('k7c.index', ['tahun' => $tahun, 'id_anggaran' => $idAnggaran, 'bulan' => $bulan]) }}" class="btn btn-ghost">Batal edit</a>
                            @endif
                            <a href="{{ route('k7c.riwayat') }}" class="btn btn-ghost">Riwayat K7C</a>
                            <span class="form-hint" style="flex-basis:100%;">
                                Rincian uang fisik selalu sama dengan isian K7B, jadi tidak perlu diisi ulang.
                            </span>
                        </div>
                    </div>
                </form>
            @endif
        @endif
    @elseif (! $error && empty($sumberList))
        <div class="alert alert-warning">Belum ada data tutup buku untuk tahun ini.</div>
    @endif

    @include('partials.referensi-k7b')
@endsection
