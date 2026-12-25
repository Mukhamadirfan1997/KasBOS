@extends('layouts.app')

@section('title', 'K7B — Register Penutupan Kas')
@section('subtitle', 'Rekap saldo, penerimaan, dan pengeluaran kas per bulan berdasarkan data ARKAS')

@section('actions')
    @if (! $error && $formulir)
        <a href="{{ route('k7b.cetak', ['tahun' => $tahun, 'id_anggaran' => $idAnggaran, 'bulan_dari' => $bulanDari, 'bulan_sampai' => $bulanSampai, 'ukuran' => $kertas['key']]) }}" target="_blank" class="btn" data-ukuran-link>Cetak Formulir K7B (PDF)</a>
    @endif
@endsection

@section('content')
    @if ($error)
        <div class="alert alert-danger">{{ $error }}</div>
    @endif

    <div class="card">
        <form method="GET" action="{{ route('k7b.index') }}" id="k7b-filter">
            <div class="form-row">
                <div class="field" style="flex:0 0 140px;">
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
                <div class="field" style="flex:1 1 280px;">
                    <label class="field-label" for="id_anggaran">Sumber Dana</label>
                    <select name="id_anggaran" id="id_anggaran" class="form-control" data-auto-submit>
                        @foreach ($sumberList as $sumber)
                            <option value="{{ $sumber['id_anggaran'] }}" @selected($sumber['id_anggaran'] === $idAnggaran)>
                                {{ $sumber['nama_sumber_dana'] }} ({{ $sumber['jumlah_bulan'] }} bulan)
                            </option>
                        @endforeach
                        @if (empty($sumberList))
                            <option value="">— tidak ada data —</option>
                        @endif
                    </select>
                </div>
                <div class="field" style="flex:0 0 150px;">
                    <label class="field-label" for="bulan_dari">Bulan dari</label>
                    <select name="bulan_dari" id="bulan_dari" class="form-control" data-auto-submit>
                        @foreach (config('k7b.nama_bulan') as $num => $nama)
                            <option value="{{ $num }}" @selected($num == $bulanDari)>{{ $nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field" style="flex:0 0 150px;">
                    <label class="field-label" for="bulan_sampai">Sampai</label>
                    <select name="bulan_sampai" id="bulan_sampai" class="form-control" data-auto-submit>
                        @foreach (config('k7b.nama_bulan') as $num => $nama)
                            <option value="{{ $num }}" @selected($num == $bulanSampai)>{{ $nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field" style="flex:0 0 auto;">
                    <button type="submit" class="btn">Tampilkan</button>
                </div>
            </div>
            <div class="form-actions">
                <span class="text-muted" style="font-size:12px;">Periode cepat:</span>
                <button type="button" class="btn btn-sm btn-ghost" data-periode="1-3">Triwulan 1</button>
                <button type="button" class="btn btn-sm btn-ghost" data-periode="4-6">Triwulan 2</button>
                <button type="button" class="btn btn-sm btn-ghost" data-periode="7-9">Triwulan 3</button>
                <button type="button" class="btn btn-sm btn-ghost" data-periode="10-12">Triwulan 4</button>
                <button type="button" class="btn btn-sm btn-ghost" data-periode="1-6">Semester 1</button>
                <button type="button" class="btn btn-sm btn-ghost" data-periode="7-12">Semester 2</button>
                <button type="button" class="btn btn-sm btn-ghost" data-periode="1-12">Setahun</button>
            </div>
            <div class="form-hint" style="margin-top:8px;">
                Pilih tahun, sumber dana, dan rentang bulan. Kotak <strong>Formulir BOS-K7b</strong> di bawah dicetak untuk
                <strong>bulan terakhir</strong> pada rentang yang dipilih.
            </div>
        </form>
    </div>

    @if (! $error && $anggaran)
        @php
            $invalidRows = collect($register)->filter(fn ($r) => ! $r['valid']);
        @endphp

        @if ($invalidRows->isNotEmpty())
            <div class="alert alert-warning">
                <strong>Perhatian:</strong> ada {{ $invalidRows->count() }} bulan yang hasil hitung penerimaan/pengeluaran dari transaksi BKU
                belum sama dengan perubahan saldo pada data tutup buku ARKAS
                ({{ $invalidRows->pluck('nama_bulan')->implode(', ') }}).
                Angka saldo tetap mengikuti data tutup buku ARKAS; periksa kembali data periode tersebut sebelum dicetak.
            </div>
        @endif

        @if (empty($register))
            <div class="alert alert-info">Tidak ada data register untuk periode yang dipilih.</div>
        @else
            @if ($formulir)
                <div class="card">
                    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-start;justify-content:space-between;">
                        <h2 class="card-title">Formulir BOS-K7b — Penutupan Kas {{ $formulir['nama_bulan'] }} {{ $formulir['tahun'] }}</h2>
                        <a href="{{ route('k7c.index', ['tahun' => $tahun, 'id_anggaran' => $idAnggaran, 'bulan' => $formulir['bulan']]) }}"
                           class="btn btn-sm" title="K7C otomatis memakai rincian uang fisik dari formulir ini">
                            Lanjut ke K7C &rarr;
                        </a>
                    </div>
                    <p class="card-sub">
                        Format cetak resmi mengikuti formulir ARKAS (1 halaman). Lengkapi rincian uang fisik di bawah bila perlu,
                        simpan, lalu cetak PDF. Rincian ini otomatis dipakai oleh K7C — tidak perlu diinput dua kali.
                    </p>

                    <div class="grid grid-2" style="margin-bottom:14px;">
                        <div class="summary-box">
                            <div class="summary-line"><span>Tanggal penutupan kas</span><strong>{{ $formulir['tanggal_penutupan_teks'] }}</strong></div>
                            <div class="summary-line"><span>Tanggal penutupan kas yang lalu</span><strong>{{ $formulir['tanggal_lalu_teks'] }}</strong></div>
                            <div class="summary-line"><span>Pemegang kas (bendahara)</span><strong>{{ $formulir['nama_pemegang_kas'] ?: '-' }}</strong></div>
                            <div class="summary-line"><span>Kepala sekolah</span><strong>{{ $formulir['nama_kepala'] ?: '-' }}</strong></div>
                        </div>
                        <div class="summary-box">
                            <div class="summary-line"><span>Jumlah total penerimaan <small class="text-muted">(saldo awal + pencairan)</small></span><strong>{{ \App\Support\Format::rupiah($formulir['penerimaan']) }}</strong></div>
                            <div class="summary-line"><span>Jumlah total pengeluaran</span><strong>{{ \App\Support\Format::rupiah($formulir['pengeluaran']) }}</strong></div>
                            <div class="summary-line" style="border-top:1px dashed #cbd5e1;margin-top:6px;padding-top:8px;">
                                <span><strong>Saldo Buku (A)</strong></span>
                                <strong>{{ \App\Support\Format::rupiah($formulir['saldo_buku']) }}</strong>
                            </div>
                            <div class="summary-line">
                                <span><strong>Saldo Kas (B)</strong></span>
                                <strong id="k7b-saldo-kas">{{ \App\Support\Format::rupiah($formulir['saldo_kas']) }}</strong>
                            </div>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('k7b.formulir') }}" id="k7b-formulir-form"
                          data-saldo-bank="{{ (float) $formulir['bank'] }}"
                          data-saldo-buku="{{ (float) $formulir['saldo_buku'] }}">
                        @csrf
                        <input type="hidden" name="tahun" value="{{ $tahun }}">
                        <input type="hidden" name="id_anggaran" value="{{ $idAnggaran }}">
                        <input type="hidden" name="bulan" value="{{ $formulir['bulan'] }}">
                        <input type="hidden" name="bulan_dari" value="{{ $bulanDari }}">
                        <input type="hidden" name="bulan_sampai" value="{{ $bulanSampai }}">

                        <div class="section-label">Saldo Kas B Terdiri Dari — Rincian Uang Fisik</div>
                        <div class="form-hint" style="margin-bottom:10px;">
                            Isi jumlah lembar/keping uang fisik yang ada di brankas. Bila bulan ini sudah dibuat K7C,
                            jumlahnya terisi otomatis dari data K7C terakhir.
                        </div>

                        <div class="pecahan-grid">
                            <div>
                                <div class="pecahan-group-title">1. Lembaran Uang Kertas</div>
                                <table class="table-compact">
                                    <thead>
                                        <tr>
                                            <th>Pecahan</th>
                                            <th class="num" style="width:90px;">Jumlah Lembar</th>
                                            <th class="num" style="width:130px;">Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    @foreach ($formulir['kertas'] as $item)
                                        <tr>
                                            <td>Rp {{ \App\Support\Format::angka($item['nilai']) }}</td>
                                            <td class="num">
                                                <input type="number" name="pecahan[{{ $item['key'] }}]" class="form-control input-count" min="0" step="1"
                                                       data-k7b-pecahan="{{ $item['nilai'] }}" data-k7b-jenis="kertas" value="{{ $item['jumlah'] }}">
                                            </td>
                                            <td class="num" data-k7b-subtotal>{{ \App\Support\Format::rupiah($item['subtotal']) }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="2" class="num"><strong>Sub Jumlah (1)</strong></td>
                                            <td class="num"><strong data-k7b-sub-kertas>{{ \App\Support\Format::rupiah($formulir['sub_kertas']) }}</strong></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            <div>
                                <div class="pecahan-group-title">2. Keping Uang Logam</div>
                                <table class="table-compact">
                                    <thead>
                                        <tr>
                                            <th>Pecahan</th>
                                            <th class="num" style="width:90px;">Jumlah Keping</th>
                                            <th class="num" style="width:130px;">Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    @foreach ($formulir['logam'] as $item)
                                        <tr>
                                            <td>Rp {{ \App\Support\Format::angka($item['nilai']) }}</td>
                                            <td class="num">
                                                <input type="number" name="pecahan[{{ $item['key'] }}]" class="form-control input-count" min="0" step="1"
                                                       data-k7b-pecahan="{{ $item['nilai'] }}" data-k7b-jenis="logam" value="{{ $item['jumlah'] }}">
                                            </td>
                                            <td class="num" data-k7b-subtotal>{{ \App\Support\Format::rupiah($item['subtotal']) }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="2" class="num"><strong>Sub Jumlah (2)</strong></td>
                                            <td class="num"><strong data-k7b-sub-logam>{{ \App\Support\Format::rupiah($formulir['sub_logam']) }}</strong></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>

                        <div class="summary-box" style="margin-top:12px;">
                            <div class="summary-line"><span>3. Saldo Bank, Surat Berharga</span><strong>{{ \App\Support\Format::rupiah($formulir['bank']) }}</strong></div>
                            <div class="summary-line" style="border-top:1px dashed #cbd5e1;margin-top:6px;padding-top:8px;">
                                <span><strong>Jumlah (1 + 2 + 3)</strong></span>
                                <strong data-k7b-jumlah>{{ \App\Support\Format::rupiah($formulir['jumlah']) }}</strong>
                            </div>
                            <div class="summary-line">
                                <span><strong>Perbedaan (A - B)</strong></span>
                                <strong data-k7b-perbedaan class="{{ abs($formulir['perbedaan']) < 1 ? 'text-success' : 'text-danger' }}">{{ \App\Support\Format::rupiah($formulir['perbedaan']) }}</strong>
                            </div>
                        </div>

                        <div style="margin-top:12px;">
                            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between;">
                                <label class="field-label" for="penjelasan_perbedaan" style="margin:0;">Penjelasan perbedaan</label>
                                <button type="button" class="btn btn-sm btn-ghost" id="k7b-auto-penjelasan">Isi otomatis dari selisih</button>
                            </div>
                            <textarea id="penjelasan_perbedaan" name="penjelasan_perbedaan" class="form-control" maxlength="1000"
                                      style="margin-top:6px;"
                                      data-k7b-penjelasan
                                      data-auto="{{ $formulir['penjelasan_kustom'] && ! old('penjelasan_perbedaan') ? '0' : '1' }}"
                                      data-auto-default="{{ $formulir['penjelasan_otomatis'] }}"
                                      placeholder="Contoh: Di Rincian Register Kas Tidak ada uang 0 rupiah">{{ old('penjelasan_perbedaan', $formulir['penjelasan']) }}</textarea>
                            <div class="form-hint" style="margin-top:4px;">
                                Otomatis terisi dari selisih Perbedaan (A &minus; B) dan <strong>tetap bisa diedit</strong>.
                                Bila diubah manual, teks Anda yang dipakai di PDF; klik <em>Isi otomatis</em> untuk mengembalikan.
                            </div>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-ghost">Simpan Rincian Formulir</button>
                            @if ($formulir['tersimpan'])
                                <span class="badge badge-success">Rincian tersimpan</span>
                            @endif
                            <span class="text-muted" style="font-size:12px;">Menyimpan rincian tidak mengubah data ARKAS.</span>
                        </div>
                    </form>

                    <form method="GET" action="{{ route('k7b.cetak') }}" target="_blank" class="print-bar">
                        <input type="hidden" name="tahun" value="{{ $tahun }}">
                        <input type="hidden" name="id_anggaran" value="{{ $idAnggaran }}">
                        <input type="hidden" name="bulan_dari" value="{{ $bulanDari }}">
                        <input type="hidden" name="bulan_sampai" value="{{ $bulanSampai }}">
                        <div class="field">
                            <label class="field-label" for="k7b-ukuran">Ukuran kertas PDF</label>
                            @include('partials.ukuran-kertas', ['selectId' => 'k7b-ukuran', 'selectedKey' => $kertas['key']])
                        </div>
                        <button type="submit" class="btn">Cetak / Buka PDF K7B</button>
                        <button type="submit" name="download" value="1" class="btn btn-ghost">Unduh PDF</button>
                        <span class="form-hint" style="flex-basis:100%;margin-top:-2px;">
                            PDF memakai format resmi <strong>Formulir BOS-K7b</strong> untuk bulan {{ $formulir['nama_bulan'] }} {{ $formulir['tahun'] }}.
                            Pilihan ukuran kertas diingat di komputer ini.
                        </span>
                    </form>
                </div>
            @endif

            <form method="POST" action="{{ route('k7b.catatan') }}">
                @csrf
                <input type="hidden" name="tahun" value="{{ $tahun }}">
                <input type="hidden" name="id_anggaran" value="{{ $idAnggaran }}">
                <input type="hidden" name="bulan_dari" value="{{ $bulanDari }}">
                <input type="hidden" name="bulan_sampai" value="{{ $bulanSampai }}">

                <div class="card card-flush">
                    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-start;justify-content:space-between;padding:16px 20px 0;">
                        <div>
                            <h2 class="card-title" style="padding:0;margin-bottom:4px;">
                                Register Penutupan Kas — {{ $anggaran['nama_sumber_dana'] }} Tahun {{ $tahun }}
                            </h2>
                            <p class="card-sub" style="margin:0;">
                                Satu baris = satu bulan tutup buku ARKAS. Baris berwarna biru adalah bulan yang sedang dipakai untuk
                                <strong>Formulir BOS-K7b</strong> di atas.
                            </p>
                        </div>
                    </div>
                    <div class="table-wrap" style="padding-top:12px;">
                        <table class="data register-table">
                            <thead>
                                <tr class="group-row">
                                    <th rowspan="2" style="width:38px;">No</th>
                                    <th rowspan="2">Bulan &amp; Tanggal Tutup Kas</th>
                                    <th colspan="5">Arus Kas Bulan Ini</th>
                                    <th colspan="3">Pemeriksaan</th>
                                    <th rowspan="2" style="min-width:170px;">Keterangan Bulanan</th>
                                </tr>
                                <tr class="sub-row">
                                    <th class="num">Pencairan Dana BOS<div class="th-note">dana BOS murni</div></th>
                                    <th class="num">Tarik Tunai<div class="th-note">dari bank</div></th>
                                    <th class="num">Saldo Bank<div class="th-note">sisa di bank</div></th>
                                    <th class="num">Realisasi Belanja<div class="th-note">belanja nyata</div></th>
                                    <th class="num">Kas Tunai<div class="th-note">sisa tunai</div></th>
                                    <th class="num">Jumlah Pecahan<div class="th-note">dari isian K7B</div></th>
                                    <th class="num">Selisih<div class="th-note">kas tunai &minus; pecahan</div></th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                            @php $registerRows = array_values($register); @endphp
                            @foreach ($registerRows as $i => $row)
                                @php
                                    $aktif = (int) $row['bulan'] === (int) ($formulir['bulan'] ?? $bulanSampai);
                                    $tglLalu = $registerRows[$i - 1]['tanggal_finish'] ?? null;
                                    $nilaiPecahan = $pecahanPerBulan[$row['bulan']] ?? null;
                                @endphp
                                <tr @class(['row-highlight' => $aktif])>
                                    <td>{{ $i + 1 }}</td>
                                    <td class="nowrap">
                                        <strong>{{ $row['nama_bulan'] }}</strong>
                                        @if ($aktif)
                                            <span class="badge badge-info" style="margin-left:4px;">Formulir K7B</span>
                                        @endif
                                        <div class="text-muted" style="font-size:11px;">
                                            Tutup: {{ $row['tanggal_finish'] ? \App\Support\Format::hariTanggalIndo($row['tanggal_finish']) : '-' }}
                                        </div>
                                        <div class="text-muted" style="font-size:11px;">
                                            Tutup kas lalu: {{ $tglLalu ? \App\Support\Format::hariTanggalIndo($tglLalu) : '-' }}
                                        </div>
                                    </td>
                                    <td class="num">{{ \App\Support\Format::rupiah($row['penerimaan']) }}</td>
                                    <td class="num">{{ \App\Support\Format::rupiah($row['tarik_tunai'] ?? 0) }}</td>
                                    <td class="num">{{ \App\Support\Format::rupiah($row['saldo_akhir_bank']) }}</td>
                                    <td class="num">{{ \App\Support\Format::rupiah($row['pengeluaran']) }}</td>
                                    <td class="num">{{ \App\Support\Format::rupiah($row['saldo_akhir_tunai']) }}</td>
                                    <td class="num">
                                        @if ($nilaiPecahan !== null)
                                            {{ \App\Support\Format::rupiah($nilaiPecahan) }}
                                        @else
                                            <span class="text-muted" title="Belum ada rincian uang fisik yang disimpan untuk bulan ini di formulir K7B">—</span>
                                        @endif
                                    </td>
                                    <td class="num {{ abs((float) $row['selisih_pemeriksaan']) < 1 ? 'text-success' : 'text-danger' }}"
                                        title="{{ $row['status_pemeriksaan'] === 'belum' ? 'Isi jumlah uang kertas & logam di formulir K7B bulan ini agar selisih menjadi 0' : 'Kas tunai menurut buku dikurangi jumlah pecahan yang diisi di K7B' }}">
                                        {{ \App\Support\Format::rupiah($row['selisih_pemeriksaan']) }}
                                    </td>
                                    <td class="nowrap">
                                        @if ($row['status_pemeriksaan'] === 'cocok')
                                            <span class="badge badge-success" title="Jumlah uang kertas & logam sama dengan kas tunai">Cocok</span>
                                        @elseif ($row['status_pemeriksaan'] === 'selisih')
                                            <span class="badge badge-danger" title="Selisih {{ \App\Support\Format::rupiah($row['selisih_pemeriksaan']) }} — periksa kembali jumlah uang kertas & logam">Perlu diperiksa</span>
                                        @else
                                            <span class="badge badge-warning" title="Rincian uang kertas & logam belum diisi di formulir K7B">Belum diisi</span>
                                        @endif
                                    </td>
                                    <td>
                                        <input type="text" name="keterangan[{{ $row['bulan'] }}]" class="form-control" maxlength="500"
                                               value="{{ $catatan[$row['bulan']] ?? '' }}" placeholder="Catatan bulan ini (opsional)">
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="2">Total {{ count($register) }} bulan<br><span class="text-muted" style="font-weight:400;font-size:11px;">Saldo Bank &amp; Kas Tunai tidak dijumlahkan karena saldo berjalan tiap bulan</span></td>
                                    <td class="num">{{ \App\Support\Format::rupiah($total['penerimaan'] ?? 0) }}</td>
                                    <td class="num">{{ \App\Support\Format::rupiah($total['tarik_tunai'] ?? 0) }}</td>
                                    <td class="num text-muted" title="Saldo berjalan, tidak dijumlahkan">—</td>
                                    <td class="num">{{ \App\Support\Format::rupiah($total['pengeluaran'] ?? 0) }}</td>
                                    <td class="num text-muted" title="Saldo berjalan, tidak dijumlahkan">—</td>
                                    <td class="num">{{ \App\Support\Format::rupiah(array_sum($pecahanPerBulan)) }}</td>
                                    <td class="num">{{ \App\Support\Format::rupiah(array_sum(array_column($register, 'selisih_pemeriksaan'))) }}</td>
                                    <td></td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <div class="table-note">
                        <strong>Keterangan singkat:</strong>
                        <span><strong>Pencairan Dana BOS</strong> = uang BOS yang diterima sekolah bulan ini.</span>
                        <span><strong>Tarik Tunai</strong> = uang yang diambil dari bank untuk kas tunai; bukan penerimaan.</span>
                        <span><strong>Saldo Bank</strong> = sisa uang di bank pada akhir bulan.</span>
                        <span><strong>Realisasi Belanja</strong> = uang yang benar-benar dibelanjakan bulan ini.</span>
                        <span><strong>Kas Tunai</strong> = sisa uang tunai di brankas pada akhir bulan.</span>
                        <span><strong>Jumlah Pecahan</strong> = jumlah uang kertas &amp; logam yang diisi di formulir K7B.</span>
                        <span><strong>Selisih</strong> = Kas Tunai dikurangi Jumlah Pecahan; 0 berarti Cocok.</span>
                        <span><strong>Status</strong> = Belum diisi, Cocok, atau Perlu diperiksa.</span>
                        <span><strong>Pajak &amp; bunga</strong> (SSPD/bunga bank) tidak dihitung karena masuk dan disetor kembali dengan jumlah sama (netral).</span>
                        <span style="flex-basis:100%;">Rumus lengkap dan bahan referensi: <a href="#dasar-referensi-k7b">Dasar Perhitungan &amp; Referensi Formulir BOS-K7b</a>.</span>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-ghost">Simpan Keterangan</button>
                    <span class="text-muted" style="font-size:12px;">Penerimaan &amp; pengeluaran dihitung dari transaksi BKU; saldo dari data tutup buku ARKAS.</span>
                </div>
            </form>
            @include('partials.referensi-k7b')
        @endif
    @endif
@endsection
