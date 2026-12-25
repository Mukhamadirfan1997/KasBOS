# Catatan Progres Pengembangan KasBOS

Terakhir diperbarui: 25 Desember 2026

## Ringkasan Produk
KasBOS adalah aplikasi desktop Windows (Electron + Laravel 13) untuk membantu
menyusun laporan BOS **K7B** dan **K7C** berdasarkan data ARKAS di komputer
pengguna. Data ARKAS tidak diubah.

## Progres yang Sudah Selesai

### 1. Rebranding LAPBOS -> KasBOS
- Nama aplikasi, ikon, splash, installer, dan artefak rilis memakai **KasBOS**.
- Folder data pengguna `%APPDATA%\KasBOS`, dengan migrasi otomatis dari
  `%APPDATA%\LAPBOS` bila ada.
- Fungsi `window.lapbos` lama tetap didukung sebagai fallback.

### 2. Autentikasi & Sesi
- Login memakai email + password akun ARKAS.
- Pesan kesalahan login dibuat lebih jelas dan tidak menampilkan detail teknis.
- Tombol **Keluar** ditempatkan di header kanan (sticky) agar selalu mudah
  dijangkau; duplikat di sidebar dihapus.

### 3. Tampilan & Tata Letak
- Tata letak responsif untuk layar laptop.
- Batasan lebar `.content` dihapus sehingga area utama terisi penuh tanpa ruang
  kosong di layar lebar.
- Seluruh tombol memakai tinggi seragam (`.btn` 36px, `.btn-sm` 32px,
  `.btn-lg` 42px) dan input memakai tinggi minimum 36px.
- Panduan penggunaan (diagnosa koneksi/passphrase) disembunyikan dari pengguna
  biasa dan hanya dapat dibuka dengan kata sandi pengembang.

### 4. Mekanisme Pembaruan Aplikasi
- Updater kustom memeriksa GitHub Releases repo
  `Mukhamadirfan1997/KasBOS`.
- HTTP 404 (belum ada rilis) diperlakukan sebagai "tidak ada pembaruan",
  bukan error. Gangguan jaringan/rate limit menampilkan pesan ramah.
- Pemeriksaan checksum SHA-256 sebelum pemasangan pembaruan.
- Kartu pembaruan diisi ulang dengan teks yang lebih manusiawi.

### 5. Optimalisasi Kecepatan
- OPcache PHP CLI diaktifkan (`opcache.enable_cli=1`, memori 128 MB,
  interned strings 16 MB, maks 20.000 berkas) plus `realpath_cache`.
- Folder `vendor` dipakai bersama melalui **junction** saat penyalinan backend,
  sehingga proses seed/pembaruan jauh lebih cepat.
- Migrasi hanya dijalankan bila penanda versi migrasi berubah.
- Kesiapan server dideteksi lewat koneksi TCP langsung ke port lokal
  (lebih ringan dibanding polling HTTP `/up`).
- Job migrasi berulang tidak dijalankan setiap kali aplikasi dibuka.

### 6. Pembersihan Bahasa
- Seluruh referensi **ASAR** dihapus dari UI, kode, installer, dan dokumentasi.
- Frasa teknis seperti "membaca/mengambil data ARKAS", "read-only",
  "database", dan "arkas.db" tidak lagi tampil di antarmuka pengguna.
- Copy login, dashboard, K7B, K7C, riwayat, selesai, dan pengaturan ditulis
  ulang agar lebih manusiawi.

### 7. Installer Profesional
- Installer NSIS berbahasa Indonesia dengan halaman sambutan yang menjelaskan
  fungsi aplikasi, keamanan data ARKAS, dan lokasi data laporan.
- Istilah baku: instalasi, pembersihan, berkas, Coba Lagi, dan seterusnya.

### 8. Pengujian & Rilis v1.0.0
- `node --check` bersih untuk `desktop/main.cjs`, `desktop/preload.cjs`,
  `desktop/zip.cjs`, dan `backend/public/js/app.js`.
- Tes PHP: **19 tes lulus (119 assertion)** saat rilis v1.0.0.
- Uji roundtrip ZIP internal dan kompatibilitas `Expand-Archive` PowerShell.
- Build installer: `dist\KasBOS-Setup-1.0.0.exe` (~158,1 MB).
- Berkas rilis: `dist\kasbos-update.json` dan `dist\KASBOS-SHA256SUMS.txt`.
- Rilis v1.0.0 dipublikasikan di GitHub Releases:
  https://github.com/Mukhamadirfan1997/KasBOS/releases/tag/v1.0.0
  dengan aset `KasBOS-Setup-1.0.0.exe`, `kasbos-update.json`, dan
  `KASBOS-SHA256SUMS.txt`.

### 9. Backup, Pemulihan, Diagnostik & Perbaikan (v1.1.0)
- K7B: kolom **Tarik Tunai** diambil dari `id_ref_bku` 3 dan 23;
  kelompok **Pemeriksaan** berisi Jumlah Pecahan, Selisih
  (`Kas Tunai − Jumlah Pecahan`), dan status `Belum diisi` / `Cocok` /
  `Perlu diperiksa`.
- Dropdown tahun K7B/K7C tidak lagi kembali ke tahun sebelumnya saat diganti;
  ID anggaran tahun lain diabaikan dan bulan dipilih otomatis.
- Tombol **Keluar** tetap di kanan atas dengan ukuran tombol standar.
- Tombol **Periksa Pembaruan** ditambahkan di sidebar menu Sistem (dialog
  pembaruan global) selain kartu di Pengaturan.
- Kartu **Backup & Pulihkan Data** di Pengaturan: membuat ZIP berisi
  `database.sqlite` (+ sidecar), logo, storage aplikasi, dan `app.key`;
  memulihkan backup dengan pencadangan otomatis lebih dulu lalu restart.
- Backup otomatis `pre-update` dan `pre-restore` disimpan di
  `%APPDATA%\KasBOS\backups` (maksimal 5 berkas otomatis terbaru).
  Pembaruan dibatalkan bila pencadangan gagal.
- Kartu **Diagnostik & Ekspor Log** di Pengaturan: ringkasan versi, sistem,
  ukuran database, dan log; ekspor ZIP log `ui.log`, `php.log`,
  `migrate.log`, log Laravel, serta ringkasan dengan sensor nilai sensitif.
- Tautan **Backup & Diagnostik** ditambahkan di sidebar menu Sistem.
- Zip backup/ekspor memakai modul internal `desktop/zip.cjs` tanpa dependensi
  tambahan.
- Tes PHP penuh: **20 tes lulus (131 assertion)**, termasuk tes regresi
  pergantian tahun K7B/K7C dan tampilan kartu backup/diagnostik.
- Build installer: `dist\KasBOS-Setup-1.1.0.exe` (~158,2 MB),
  SHA-256 `c2ee83652f6829e9ee6fc5d4a97d7b47a860acfdd081dc7735ce5f99f3f1170e`.
- Rilis v1.1.0 dipublikasikan di GitHub Releases:
  https://github.com/Mukhamadirfan1997/KasBOS/releases/tag/v1.1.0
  dengan aset `KasBOS-Setup-1.1.0.exe`, `kasbos-update.json`, dan
  `KASBOS-SHA256SUMS.txt`.
- Lompat versi (mis. 1.0.0 -> 1.2.0) aman karena updater memasang installer
  lengkap, memverifikasi SHA-256, mencadangkan data lebih dulu, dan Laravel
  menjalankan seluruh migrasi tertunda secara berurutan saat startup.

### 10. Kebersihan Repo & Data Pribadi
- `PEDOMAN PROJEK-ARKAS/`, `CETAK K7B-K7C 2024_SDN TOYANING I.xlsm`, dan
  `SDN TOYANING II K7B-K7C JANUARI 2024.pdf` dikeluarkan dari pelacakan git
  dan ditambahkan ke `.gitignore` (`/*.xlsm`, `/*.xlsx`, `/*.pdf`, `/*.csv`,
  `/*.docx`, `/PEDOMAN PROJEK-ARKAS/`).
- Riwayat git ditulis ulang dengan `git filter-branch` untuk menghapus ketiga
  berkas pribadi dari semua commit, lalu `refs/original`, reflog, dan objek
  lama dibersihkan (`git gc --prune=now`).
- Force-push `main` dan tag `v1.0.0`, `v1.1.0` ke GitHub. Pohon berkas di
  `main` dan tag sudah diverifikasi bersih dari berkas pribadi.
- Berkas pribadi tetap tersimpan lokal di komputer dan tidak ikut ter-commit.

### 11. Perbaikan Pemasang Pembaruan (v1.1.1)
- Ditemukan saat uji pembaruan 1.0.0 -> 1.1.0: skrip pemasang yang dijalankan
  dengan `spawn({detached: true})` ikut dihentikan Windows bersama proses
  Electron, sehingga installer tidak pernah berjalan dan status tertahan di
  "installing".
- Peluncur installer kini dijalankan lewat `cmd.exe start "" /min powershell.exe`
  sehingga tetap hidup setelah aplikasi ditutup; argumen yang mengandung spasi
  dikutip dengan benar.
- Kegagalan meluncurkan pemasang kini menulis status `failed` dan menampilkan
  pesan kesalahan.
- Status `installing` yang menggantung dari sesi sebelumnya otomatis
  direkonsiliasi saat aplikasi dibuka (`done` bila versi terpasang sudah lebih
  baru, selain itu `failed` agar pengguna bisa mencoba lagi).
- Catatan: pengguna v1.0.0 masih menjalankan kode peluncur lama, jadi perlu
  memasang v1.1.1 secara manual satu kali; setelah itu pembaruan otomatis
  berjalan normal.

### 12. Pemulihan Layar Putih (v1.1.2)
- Saat pertama dibuka setelah instalasi, proses GPU Chromium dapat crash
  (`--gpu-recent-crash-count=1`) dan meninggalkan jendela putih kosong.
- Aplikasi kini mendengarkan `child-process-gone` (GPU) dan
  `render-process-gone`: bila proses crash, jendela dimuat ulang otomatis
  setelah 800 ms dan kejadian dicatat di `ui.log`.

### 13. Register K7B Murni & Urutan Kolom Baru (v1.1.3)
- Urutan kolom register K7B: No, Bulan & Tanggal Tutup Kas,
  **Pencairan Dana BOS**, **Tarik Tunai**, **Saldo Bank**,
  **Realisasi Belanja**, **Kas Tunai**, Jumlah Pecahan, Selisih, Status,
  Keterangan Bulanan.
- **Pencairan Dana BOS** kini murni `id_ref_bku = 2` (Terima Dana BOS).
- **Realisasi Belanja** hanya pengeluaran nyata (tanpa setoran pajak/bunga).
- Pasangan pajak & bunga (`6↔7`, `10↔11`, `26↔27`, `30↔31`) diperlakukan
  netral karena diterima dan disetor dengan jumlah sama tiap bulan; tidak
  dihitung di penerimaan maupun pengeluaran. Validasi saldo tetap cocok
  (selisih 0) untuk seluruh bulan pada anggaran utama 2024–2026.
- Keterangan kolom di bawah tabel ditulis ulang menjadi kalimat singkat
  yang mudah dipahami, termasuk penjelasan pajak & bunga netral.
- Tes: 20 tes lulus; `LaporanFlowTest` 10 tes / 87 assertion termasuk cek
  urutan kolom dan angka murni 2026 (180.320.000, bukan 188.061.545).

### 14. Nomor Tabel & Penerimaan Saldo Berjalan Form K7B (v1.1.4)
- Nomor urut register K7B diperbaiki: memakai indeks urut baris
  (`array_values`), bukan kunci bulan, sehingga tabel dimulai dari No 1.
- **Jumlah Total Penerimaan** pada formulir BOS-K7b kini = saldo awal bulan
  (bank + tunai) + pencairan Dana BOS bulan itu, sehingga
  `D - K = Saldo Buku` selalu logis. Contoh Desember 2024:
  penerimaan 16.455.000, pengeluaran 16.455.000, saldo buku 0 (bukan
  penerimaan 0 dengan pengeluaran 16.455.000).
- Ringkasan formulir di layar diberi label kecil "(saldo awal + pencairan)".
- Tes: 21 tes lulus; `LaporanFlowTest` 11 tes / 98 assertion.

### 15. Toleransi Pembulatan & Panel Dasar Perhitungan/Referensi (v1.1.5)
- Selisih pecahan rupiah di bawah Rp 1 (mis. `0,4` atau `0,99` akibat
  pembulatan data) kini dianggap nol pada K7B (perbedaan & penjelasan
  otomatis), status pemeriksaan register, K7C (selisih, riwayat, selesai),
  dan kalkulator JavaScript. Selisih mulai Rp 1 tetap ditampilkan.
- Ditambahkan panel **Dasar Perhitungan & Referensi Formulir BOS-K7b**
  (partial `partials/referensi-k7b.blade.php`) di halaman K7B dan K7C:
  - Rumus D = saldo awal bank + tunai + pencairan, K = realisasi belanja,
    A = D - K (saldo bank + tunai), B = uang kertas + logam + saldo bank,
    Perbedaan = A - B, pajak & bunga netral.
  - Tautan panduan pengisian K7b/K7c (Scribd) dan sistematika laporan
    keuangan BOS, serta kutipan contoh cetakan resmi ARKAS SDN Toyaning II
    Januari 2024 (D 75.440.000; K 3.411.000; A = B = 72.029.000; Perbedaan 0).
  - Catatan bahwa template Excel sekolah yang memakai D = saldo bank dan
    K = tarik tunai menghasilkan A hanya bank (A != B), berbeda dari formulir.
- Tautan referensi dibuka di browser default melalui penanganan tautan
  eksternal Electron; tabel register diberi tautan ke panel referensi.
- Tes: 22 tes lulus / 149 assertion; `node --check backend/public/js/app.js`
  bersih.

### 16. Pembaruan Tahan Installer Lambat (v1.1.6)
- Ditemukan saat pembaruan 1.1.4 -> 1.1.5 di komputer pengguna: installer
  NSIS butuh sekitar 12 menit (ribuan berkas backend + pemindaian antivirus),
  sedangkan peluncur `install-update.ps1` hanya menunggu 10 menit
  (`WaitForExit(600000)`) lalu menandai `done` dan membuka aplikasi terlalu
  dini. Akibatnya aplikasi 1.1.5 tampil dengan galat "Runtime PHP bawaan tidak
  ditemukan" padahal installer baru selesai 2 menit kemudian.
- Perbaikan peluncur pembaruan: menunggu installer hingga 30 menit, lalu
  memverifikasi `KasBOS.exe`, `resources\php\php.exe`, dan
  `resources\backend\artisan` sebelum menandai `done` dan membuka aplikasi;
  bila gagal/timeout ditulis status `failed` dengan pesan yang jelas.
- Perbaikan aplikasi: bila dibuka saat berkas hasil ekstraksi installer belum
  lengkap, main process menampilkan splash dan menunggu (hingga 10 menit)
  sampai runtime PHP + backend tersedia sebelum melanjutkan, sehingga
  pembaruan dari versi lama yang masih memakai peluncur lama tetap mulus.
- Verifikasi di komputer pengguna: aplikasi 1.1.5 (diperbaiki manual dengan
  membuka ulang) berjalan normal dan memuat panel referensi.

## Langkah Berikutnya (Usulan)
- Uji coba instalasi bersih dan pembaruan dari v1.0.0 ke v1.1.0 di komputer
  pengguna.
- Tambahkan test otomatis untuk alur updater (404, rate limit, unduhan sukses)
  dan alur backup/pulihkan.
- Dokumentasikan panduan unggah rilis berkala dengan `scripts\rilis.ps1`.
