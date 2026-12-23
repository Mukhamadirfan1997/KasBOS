@extends('layouts.app')

@section('title', 'Pengaturan')
@section('subtitle', 'Pengaturan ARKAS, ukuran kertas PDF, penanda tangan, dan kop laporan')

@section('content')
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid {{ $devUnlocked ? 'grid-2' : '' }}" style="align-items:start;">
        @if ($devUnlocked)
        <div>
            <div class="card">
                <h2 class="card-title">Diagnosa Koneksi ARKAS</h2>
                <p class="card-sub">Aplikasi terhubung ke <span class="mono">arkas.db</span> tanpa mengubah isinya (SQLCipher/FFI). Data ARKAS tetap aman.</p>
                <dl class="kv">
                    <dt>Status koneksi</dt>
                    <dd>
                        <span class="avatar-dot {{ $diagnostics['connected'] ? 'ok' : 'bad' }}"></span>
                        {{ $diagnostics['connected'] ? 'Terhubung (mode aman)' : 'Tidak terhubung' }}
                    </dd>
                    <dt>Database ARKAS</dt>
                    <dd class="mono" style="font-size:11.5px;">
                        {{ $diagnostics['db_path'] }}
                        <span class="badge {{ $diagnostics['db_exists'] ? 'badge-success' : 'badge-danger' }}">{{ $diagnostics['db_exists'] ? 'ditemukan' : 'tidak ada' }}</span>
                    </dd>
                    <dt>sqlite3.dll ARKAS</dt>
                    <dd class="mono" style="font-size:11.5px;">
                        {{ $diagnostics['dll_path'] }}
                        <span class="badge {{ $diagnostics['dll_exists'] ? 'badge-success' : 'badge-danger' }}">{{ $diagnostics['dll_exists'] ? 'ditemukan' : 'tidak ada' }}</span>
                    </dd>
                    <dt>Ekstensi FFI</dt>
                    <dd><span class="badge {{ $diagnostics['ffi'] ? 'badge-success' : 'badge-danger' }}">{{ $diagnostics['ffi'] ? 'aktif' : 'tidak aktif' }}</span></dd>
                    <dt>Passphrase manual</dt>
                    <dd><span class="badge {{ $diagnostics['has_password_override'] ? 'badge-info' : 'badge-warning' }}">{{ $diagnostics['has_password_override'] ? 'tersimpan (terenkripsi)' : 'memakai instalasi ARKAS' }}</span></dd>
                    @if ($diagnostics['versions'])
                        <dt>Versi engine</dt>
                        <dd class="mono" style="font-size:11.5px;">
                            SQLite {{ $diagnostics['versions']['sqlite_version'] ?? '?' }} &middot; SQLCipher {{ $diagnostics['versions']['sqlcipher_version'] ?? '?' }}
                        </dd>
                    @endif
                    @if (! empty($diagnostics['sekolah']['nama']))
                        <dt>Sekolah</dt>
                        <dd>{{ $diagnostics['sekolah']['nama'] }} <span class="text-muted">(NPSN {{ $diagnostics['sekolah']['npsn'] }})</span></dd>
                    @endif
                </dl>
                @if ($diagnostics['error'])
                    <div class="alert alert-danger" style="margin-top:14px;margin-bottom:0;">
                        <strong>Kesalahan:</strong> {{ $diagnostics['error'] }}
                    </div>
                @endif
            </div>

            <div class="card">
                <h2 class="card-title">Passphrase Database ARKAS (Opsional)</h2>
                <p class="card-sub">Bila koneksi otomatis belum berhasil, masukkan passphrase database ARKAS secara manual. Passphrase disimpan terenkripsi di komputer ini dan tidak ditampilkan kembali.</p>
                <form method="POST" action="{{ route('pengaturan.passphrase') }}" autocomplete="off">
                    @csrf
                    <div style="margin-bottom:12px;">
                        <label class="field-label" for="passphrase">Passphrase database</label>
                        <input type="password" id="passphrase" name="passphrase" class="form-control" required autocomplete="new-password" placeholder="Masukkan passphrase arkas.db">
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn">Uji &amp; Simpan Passphrase</button>
                    </div>
                </form>
                @if ($diagnostics['has_password_override'])
                    <form method="POST" action="{{ route('pengaturan.passphrase.clear') }}" style="margin-top:8px;" data-confirm="Hapus passphrase manual dan kembali memakai passphrase dari instalasi ARKAS?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-ghost btn-sm">Hapus Passphrase Manual</button>
                    </form>
                @endif
            </div>
        </div>
        @endif

        <div>
            <div class="card">
                <h2 class="card-title">Penanda Tangan Laporan</h2>
                <p class="card-sub">Kosongkan kolom untuk memakai data penanda tangan dari ARKAS (sesuai tahun anggaran). Isi hanya bila ingin menimpa untuk semua laporan.</p>
                <form method="POST" action="{{ route('pengaturan.update') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="section-label">Ukuran Kertas Default PDF</div>
                    <div class="form-row">
                        <div class="field">
                            <label class="field-label" for="ukuran_kertas">Ukuran kertas</label>
                            <select name="ukuran_kertas" id="ukuran_kertas" class="form-control">
                                @foreach ($ukuranList as $key => $item)
                                    <option value="{{ $key }}" @selected($key === ($ukuran['key'] ?? 'a4'))>
                                        {{ $item['label'] }} ({{ $item['keterangan'] }})
                                    </option>
                                @endforeach
                            </select>
                            <div class="form-hint">Dipakai saat mencetak PDF K7B/K7C. Ukuran tetap bisa diganti sebelum mencetak; pilihan terakhir diingat di komputer ini.</div>
                        </div>
                    </div>

                    <div class="section-label">Penanda Tangan Laporan</div>
                    <div class="form-row">
                        <div class="field">
                            <label class="field-label">Nama Kepala Sekolah</label>
                            <input type="text" name="ttd_kepala_nama" class="form-control" value="{{ old('ttd_kepala_nama', $overrides['ttd_kepala_nama'] ?? '') }}" placeholder="{{ $ttd['kepala_nama'] ?? '' }}">
                        </div>
                        <div class="field" style="flex:0 0 200px;">
                            <label class="field-label">NIP</label>
                            <input type="text" name="ttd_kepala_nip" class="form-control" value="{{ old('ttd_kepala_nip', $overrides['ttd_kepala_nip'] ?? '') }}" placeholder="{{ $ttd['kepala_nip'] ?? '' }}">
                        </div>
                    </div>

                    <div class="section-label">Bendahara</div>
                    <div class="form-row">
                        <div class="field">
                            <label class="field-label">Nama Bendahara</label>
                            <input type="text" name="ttd_bendahara_nama" class="form-control" value="{{ old('ttd_bendahara_nama', $overrides['ttd_bendahara_nama'] ?? '') }}" placeholder="{{ $ttd['bendahara_nama'] ?? '' }}">
                        </div>
                        <div class="field" style="flex:0 0 200px;">
                            <label class="field-label">NIP</label>
                            <input type="text" name="ttd_bendahara_nip" class="form-control" value="{{ old('ttd_bendahara_nip', $overrides['ttd_bendahara_nip'] ?? '') }}" placeholder="{{ $ttd['bendahara_nip'] ?? '' }}">
                        </div>
                    </div>

                    <div class="section-label">Komite Sekolah</div>
                    <div class="form-row">
                        <div class="field">
                            <label class="field-label">Nama Komite</label>
                            <input type="text" name="ttd_komite_nama" class="form-control" value="{{ old('ttd_komite_nama', $overrides['ttd_komite_nama'] ?? '') }}" placeholder="{{ $ttd['komite_nama'] ?? '' }}">
                        </div>
                        <div class="field" style="flex:0 0 200px;">
                            <label class="field-label">NIP</label>
                            <input type="text" name="ttd_komite_nip" class="form-control" value="{{ old('ttd_komite_nip', $overrides['ttd_komite_nip'] ?? '') }}" placeholder="{{ $ttd['komite_nip'] ?? '' }}">
                        </div>
                    </div>

                    <div class="section-label">Surat Keputusan (SK) untuk K7C</div>
                    <div class="form-hint" style="margin:-2px 0 4px;">
                        Nomor dan tanggal SK dikelola di bagian <a href="#riwayat-sk"><strong>Riwayat SK &amp; Deteksi Pergantian Penandatangan</strong></a>
                        di bawah, agar pergantian Kepala Sekolah atau Bendahara otomatis memakai SK yang berlaku pada tanggal laporan.
                    </div>

                    <div class="section-label">Tempat Tanda Tangan</div>
                    <div class="form-row">
                        <div class="field">
                            <label class="field-label">Kota / Kecamatan</label>
                            <input type="text" name="tempat_ttd" class="form-control" value="{{ old('tempat_ttd', $overrides['tempat_ttd'] ?? '') }}" placeholder="Contoh: Rejoso">
                            <div class="form-hint">Dipakai sebagai awalan tanggal pada blok tanda tangan PDF.</div>
                        </div>
                    </div>

                    <div class="section-label">Logo / Kop Sekolah (Opsional)</div>
                    <div class="form-row">
                        <div class="field">
                            <label class="field-label">Unggah logo (PNG/JPG, maks 2 MB)</label>
                            <input type="file" name="logo" class="form-control" accept="image/png,image/jpeg">
                            <div class="form-hint">Logo tampil di kiri kop laporan PDF. Bila tidak diunggah, kop hanya berisi teks.</div>
                        </div>
                        @if ($logo)
                            <div class="field" style="flex:0 0 120px;text-align:center;">
                                <img src="{{ $logo }}" alt="Logo sekolah" style="max-height:70px;max-width:110px;border:1px solid #e2e8f0;border-radius:8px;padding:4px;background:#fff;">
                                <label style="display:flex;align-items:center;gap:6px;font-size:12px;margin-top:6px;justify-content:center;">
                                    <input type="checkbox" name="hapus_logo" value="1"> Hapus logo
                                </label>
                            </div>
                        @endif
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn">Simpan Pengaturan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="card" id="riwayat-sk">
        <h2 class="card-title">Riwayat SK &amp; Deteksi Pergantian Penandatangan</h2>
        <p class="card-sub">
            Aplikasi membandingkan daftar penanda tangan pada ARKAS dengan SK yang tersimpan.
            Bila Kepala Sekolah atau Bendahara berganti, tambahkan SK baru beserta tanggal mulai berlakunya. K7C otomatis memilih
            SK yang berlaku pada tanggal pemeriksaan; K7C lama tetap memakai SK yang tersimpan di laporannya.
        </p>

        @if (session('status'))
            <div class="alert alert-success" style="margin-bottom:12px;">{{ session('status') }}</div>
        @endif

        @if (! empty($perubahan))
            <div class="alert alert-warning" style="margin-bottom:14px;">
                <strong>Perubahan data penanda tangan:</strong>
                <span>Data penanda tangan pada ARKAS berbeda dengan SK yang berlaku pada periode tersebut.</span>
                <ul style="margin:8px 0 4px 18px;">
                    @foreach ($perubahan as $p)
                        <li style="margin-bottom:6px;">
                            <strong>{{ $p['label'] }}</strong>
                            @if (! empty($p['tahun'])) tahun {{ $p['tahun'] }}@endif:
                            ARKAS mencatat <strong>{{ $p['arkas_nama'] ?: '-' }}</strong>
                            @if ($p['arkas_nip'] !== '') (NIP {{ $p['arkas_nip'] }}) @endif
                            @if ($p['arkas_mulai'] !== '')
                                mulai {{ \App\Support\Format::tanggalIndo($p['arkas_mulai']) }}
                            @endif
                            @if ($p['arkas_selesai'] !== '')
                                s.d. {{ \App\Support\Format::tanggalIndo($p['arkas_selesai']) }}
                            @endif,
                            sedangkan SK yang berlaku untuk periode itu tercatat untuk
                            <strong>{{ $p['sk_nama'] }}</strong>
                            @if ($p['sk_nomor'] !== '') (No. {{ $p['sk_nomor'] }}) @endif.
                            @if ($p['id_penjab'] !== '')
                                <a class="btn btn-sm" style="margin-left:6px;"
                                   href="{{ route('pengaturan.index', ['sk_jenis' => $p['jenis'], 'sk_penjab' => $p['id_penjab']]) }}#form-sk">
                                    Isi SK {{ $p['arkas_nama'] ?: $p['label'] }}
                                </a>
                            @endif
                        </li>
                    @endforeach
                </ul>
                Klik <strong>Isi SK …</strong> agar formulir di bawah terisi otomatis dengan nama, NIP, dan tanggal mulai dari ARKAS.
                Bila tanggal mulai SK baru lebih besar dari SK berjalan, masa berlaku SK lama otomatis ditutup sehari sebelumnya.
            </div>
        @endif

        @if ($skList->isEmpty())
            <div class="alert alert-info" style="margin-bottom:14px;">
                Riwayat SK masih kosong. Data ARKAS saat ini: Kepala Sekolah
                <strong>{{ $penjab['ks'] ?? '-' }}</strong>, Bendahara <strong>{{ $penjab['bendahara'] ?? '-' }}</strong>.
                Tambahkan SK di bawah agar pergantian penandatangan bisa dideteksi.
            </div>
        @else
            <div class="table-wrap" style="margin-bottom:16px;">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Peran</th>
                            <th>Nama / NIP</th>
                            <th>No. SK &amp; Tanggal SK</th>
                            <th>Berlaku</th>
                            <th style="width:80px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($skList as $item)
                        <tr>
                            <td><strong>{{ $item->jenis === 'kepala' ? 'Kepala Sekolah' : 'Bendahara' }}</strong></td>
                            <td>
                                {{ $item->nama }}
                                @if ($item->nip)
                                    <div class="text-muted" style="font-size:11px;">NIP. {{ $item->nip }}</div>
                                @endif
                            </td>
                            <td>
                                {{ $item->nomor_sk ?: '-' }}
                                <div class="text-muted" style="font-size:11px;">
                                    Tanggal SK: {{ $item->tanggal_sk ? \App\Support\Format::tanggalIndo($item->tanggal_sk->format('Y-m-d')) : '-' }}
                                </div>
                            </td>
                            <td class="nowrap" style="font-size:12px;">
                                {{ $item->berlaku_mulai ? \App\Support\Format::tanggalIndo($item->berlaku_mulai->format('Y-m-d')) : '-' }}
                                &ndash;
                                {{ $item->berlaku_sampai ? \App\Support\Format::tanggalIndo($item->berlaku_sampai->format('Y-m-d')) : 'sekarang' }}
                                @if ($item->id_penjab)
                                    <div class="text-muted" style="font-size:10.5px;">ID Penjab ARKAS: {{ $item->id_penjab }}</div>
                                @endif
                            </td>
                            <td>
                                <form method="POST" action="{{ route('pengaturan.sk.destroy', $item) }}" data-confirm="Hapus riwayat SK {{ $item->jenis }} untuk {{ $item->nama }}?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <div class="grid grid-2" id="form-sk">
            @php
                $sumberKepala = $formSumber['kepala'] ?? [];
                $sumberBendahara = $formSumber['bendahara'] ?? [];
                $formKepala = [
                    'jenis' => 'kepala',
                    'judul' => 'Tambah SK Kepala Sekolah',
                    'nama' => $sumberKepala['ks'] ?? '',
                    'nip' => $sumberKepala['nip_ks'] ?? '',
                    'mulai' => $sumberKepala['tanggal_mulai'] ?? date('Y-m-d'),
                    'sampai' => $sumberKepala['tanggal_selesai'] ?? '',
                    'id_penjab' => $sumberKepala['id_penjab'] ?? '',
                    'tahun' => $sumberKepala['tahun'] ?? '',
                ];
                $formBendahara = [
                    'jenis' => 'bendahara',
                    'judul' => 'Tambah SK Bendahara',
                    'nama' => $sumberBendahara['bendahara'] ?? '',
                    'nip' => $sumberBendahara['nip_bendahara'] ?? '',
                    'mulai' => $sumberBendahara['tanggal_mulai'] ?? date('Y-m-d'),
                    'sampai' => $sumberBendahara['tanggal_selesai'] ?? '',
                    'id_penjab' => $sumberBendahara['id_penjab'] ?? '',
                    'tahun' => $sumberBendahara['tahun'] ?? '',
                ];
            @endphp

            @foreach ([$formKepala, $formBendahara] as $form)
                <div class="summary-box" id="form-sk-{{ $form['jenis'] }}">
                    <div class="section-label" style="margin-top:0;">{{ $form['judul'] }}</div>
                    @if (! empty($form['tahun']) || $form['nama'] !== '' || $form['nip'] !== '')
                        <div class="form-hint" style="margin:-2px 0 8px;">
                            Data ARKAS
                            @if (! empty($form['tahun'])) tahun {{ $form['tahun'] }}@endif
                            @if (! empty($form['id_penjab'])) (ID Penjab: {{ $form['id_penjab'] }}) @endif:
                            <strong>{{ $form['nama'] ?: '-' }}</strong>
                            @if ($form['nip'] !== '') (NIP {{ $form['nip'] }}) @endif.
                            Lengkapi nomor dan tanggal SK, lalu simpan.
                        </div>
                    @endif
                    <form method="POST" action="{{ route('pengaturan.sk.store') }}">
                        @csrf
                        <input type="hidden" name="jenis" value="{{ $form['jenis'] }}">
                        <input type="hidden" name="id_penjab" value="{{ $form['id_penjab'] }}">
                        <div class="form-row">
                            <div class="field">
                                <label class="field-label">Nama</label>
                                <input type="text" name="nama" class="form-control" value="{{ old('nama', $form['nama']) }}" required>
                            </div>
                            <div class="field" style="flex:0 0 150px;">
                                <label class="field-label">NIP</label>
                                <input type="text" name="nip" class="form-control" value="{{ old('nip', $form['nip']) }}">
                            </div>
                        </div>
                        <div class="form-row" style="margin-top:8px;">
                            <div class="field">
                                <label class="field-label">No. SK</label>
                                <input type="text" name="nomor_sk" class="form-control" maxlength="120" placeholder="Nomor SK">
                            </div>
                            <div class="field" style="flex:0 0 170px;">
                                <label class="field-label">Tanggal SK</label>
                                <input type="date" name="tanggal_sk" class="form-control">
                            </div>
                        </div>
                        <div class="form-row" style="margin-top:8px;">
                            <div class="field">
                                <label class="field-label">Berlaku mulai</label>
                                <input type="date" name="berlaku_mulai" class="form-control" value="{{ old('berlaku_mulai', $form['mulai']) }}" required>
                            </div>
                            <div class="field" style="flex:0 0 170px;">
                                <label class="field-label">Berlaku sampai (opsional)</label>
                                <input type="date" name="berlaku_sampai" class="form-control" value="{{ old('berlaku_sampai', $form['sampai']) }}">
                            </div>
                        </div>
                        <div class="form-hint" style="margin-top:6px;">
                            Kosongkan “Berlaku sampai” bila SK ini masih berjalan. Bila nanti ditambah SK baru yang mulai setelahnya,
                            masa berlaku SK ini ditutup otomatis sehari sebelum SK baru mulai.
                        </div>
                        <div class="form-actions" style="margin-top:10px;">
                            <button type="submit" class="btn btn-sm">Simpan SK {{ $form['jenis'] === 'kepala' ? 'Kepala Sekolah' : 'Bendahara' }}</button>
                        </div>
                    </form>
                </div>
            @endforeach
        </div>
    </div>

    <div class="grid grid-2" style="align-items:start;">
        <div class="card" id="backup-data">
            <h2 class="card-title">Backup &amp; Pulihkan Data</h2>
            <p class="card-sub">
                Simpan data lokal KasBOS (laporan K7C, isian K7B, pengaturan, SK, logo, dan kunci enkripsi)
                ke satu berkas ZIP, atau pulihkan dari backup sebelumnya. Data ARKAS tidak ikut dicadangkan
                karena tidak pernah diubah oleh KasBOS.
            </p>
            <div class="backup-widget" data-backup-widget>
                <div class="alert alert-info" data-desktop-only style="display:none;margin-bottom:0;">
                    Fitur backup dan pemulihan hanya tersedia saat KasBOS dijalankan sebagai aplikasi desktop.
                </div>
                <div data-maintenance-panel style="display:none;">
                    <div class="summary-box" style="margin-bottom:12px;">
                        <div class="summary-line"><span>Database lokal</span><strong data-backup-db-info>-</strong></div>
                        <div class="summary-line"><span>Backup terakhir</span><strong data-backup-last>-</strong></div>
                        <div class="summary-line"><span>Status</span><strong data-backup-status>Belum ada tindakan</strong></div>
                    </div>
                    <div class="form-hint" style="margin-bottom:10px;">
                        Sebelum pembaruan atau pemulihan, aplikasi otomatis mencadangkan data terlebih dahulu
                        (5 backup otomatis terakhir disimpan di folder data aplikasi).
                    </div>
                    <div class="form-actions" style="margin-top:0;">
                        <button type="button" class="btn" data-backup-create>Buat Backup</button>
                        <button type="button" class="btn btn-ghost" data-backup-restore>Pulihkan Backup</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="card" id="diagnostik-log">
            <h2 class="card-title">Diagnostik &amp; Ekspor Log</h2>
            <p class="card-sub">
                Lihat ringkasan kondisi aplikasi dan simpan log terbaru ke satu berkas ZIP untuk keperluan
                pemeriksaan bila terjadi kendala. Nilai sensitif seperti passphrase dan token disensor otomatis.
            </p>
            <div class="diagnostics-widget" data-diagnostics-widget>
                <div class="alert alert-info" data-desktop-only style="display:none;margin-bottom:0;">
                    Ekspor log hanya tersedia saat KasBOS dijalankan sebagai aplikasi desktop.
                </div>
                <div data-maintenance-panel style="display:none;">
                    <div class="summary-box" style="margin-bottom:12px;">
                        <div class="summary-line"><span>Versi aplikasi</span><strong data-diag-version>-</strong></div>
                        <div class="summary-line"><span>Sistem</span><strong data-diag-system>-</strong></div>
                        <div class="summary-line"><span>Database lokal</span><strong data-diag-db>-</strong></div>
                        <div class="summary-line"><span>Log tersedia</span><strong data-diag-logs>-</strong></div>
                        <div class="summary-line"><span>Status</span><strong data-diag-status>Belum ada tindakan</strong></div>
                    </div>
                    <div class="form-actions" style="margin-top:0;">
                        <button type="button" class="btn" data-diag-export>Ekspor Log &amp; Diagnostik</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card" id="pembaruan-aplikasi">
        <h2 class="card-title">Pembaruan Aplikasi</h2>
        <p class="card-sub">
            Periksa ketersediaan versi terbaru KasBOS. Bila tersedia, pembaruan akan diunduh, diverifikasi keamanannya,
            lalu dipasang di komputer ini.
        </p>
        <div class="update-widget" data-update-widget>
            <div class="alert alert-info" data-update-unsupported style="display:none;margin-bottom:0;">
                Pembaruan otomatis hanya tersedia saat KasBOS dijalankan sebagai aplikasi desktop.
            </div>
            <div data-update-panel style="display:none;">
                <div class="summary-box" style="margin-bottom:12px;">
                    <div class="summary-line"><span>Versi terpasang</span><strong data-update-local>-</strong></div>
                    <div class="summary-line"><span>Versi terbaru</span><strong data-update-remote>-</strong></div>
                    <div class="summary-line"><span>Status</span><strong data-update-status>Belum diperiksa</strong></div>
                </div>
                <div class="form-hint" data-update-notes style="margin-bottom:10px;white-space:pre-line;"></div>
                <div class="form-actions" style="margin-top:0;">
                    <button type="button" class="btn" data-update-check>Periksa Pembaruan</button>
                    <button type="button" class="btn btn-success" data-update-install style="display:none;">Unduh &amp; Pasang Pembaruan</button>
                </div>
            </div>
        </div>
    </div>

    <div class="card" id="area-pengembang">
        @if ($devUnlocked)
            <h2 class="card-title">Mode Pengembang Aktif</h2>
            <p class="card-sub">Diagnosa koneksi ARKAS dan pengaturan passphrase manual sedang ditampilkan untuk sesi login ini.</p>
            <form method="POST" action="{{ route('pengaturan.dev.lock') }}">
                @csrf
                <button type="submit" class="btn btn-ghost">Kunci Area Pengembang</button>
            </form>
        @else
            <h2 class="card-title">Area Pengembang</h2>
            <p class="card-sub">
                Informasi konfigurasi teknis (path database, DLL, versi engine, passphrase) disembunyikan dari pengguna.
                Masukkan sandi pengembang untuk menampilkannya pada sesi ini.
            </p>
            @if ($errors->has('dev_password'))
                <div class="alert alert-danger">{{ $errors->first('dev_password') }}</div>
            @endif
            <form method="POST" action="{{ route('pengaturan.dev.unlock') }}" autocomplete="off">
                @csrf
                <div class="form-row">
                    <div class="field" style="flex:0 1 280px;">
                        <label class="field-label" for="dev_password">Sandi pengembang</label>
                        <input type="password" id="dev_password" name="dev_password" class="form-control" required autocomplete="off">
                    </div>
                    <div class="field" style="flex:0 0 auto;">
                        <button type="submit" class="btn btn-ghost">Buka Area Pengembang</button>
                    </div>
                </div>
            </form>
        @endif
    </div>
@endsection
