# Catatan Progres Pengembangan KasBOS

Terakhir diperbarui: 23 Desember 2026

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

### 8. Pengujian & Rilis
- `node --check` bersih untuk `desktop/main.cjs`, `desktop/preload.cjs`,
  dan `backend/public/js/app.js`.
- Tes PHP: **19 tes lulus (119 assertion)**.
- Build installer: `dist\KasBOS-Setup-1.0.0.exe` (~158,1 MB).
- Berkas rilis: `dist\kasbos-update.json` dan `dist\KASBOS-SHA256SUMS.txt`.
- Rilis v1.0.0 dipublikasikan di GitHub Releases:
  https://github.com/Mukhamadirfan1997/KasBOS/releases/tag/v1.0.0
  dengan aset `KasBOS-Setup-1.0.0.exe`, `kasbos-update.json`, dan
  `KASBOS-SHA256SUMS.txt`.

### 9. Backup, Pemulihan, Diagnostik (v1.1.0)
- Kartu **Backup & Pulihkan Data** di Pengaturan: membuat ZIP berisi
  `database.sqlite` (+ sidecar), logo, storage aplikasi, dan `app.key`;
  memulihkan backup dengan pencadangan otomatis lebih dulu lalu restart.
- Backup otomatis `pre-update` dan `pre-restore` disimpan di
  `%APPDATA%\KasBOS\backups` (maksimal 5 berkas otomatis terbaru).
- Kartu **Diagnostik & Ekspor Log** di Pengaturan: ringkasan versi, sistem,
  ukuran database, dan log; ekspor ZIP log `ui.log`, `php.log`,
  `migrate.log`, log Laravel, serta ringkasan dengan sensor nilai sensitif.
- Tautan **Backup & Diagnostik** ditambahkan di sidebar menu Sistem.
- Zip backup/ekspor memakai modul internal `desktop/zip.cjs` tanpa dependensi
  tambahan.
- Dropdown tahun K7B/K7C tidak lagi kembali ke tahun sebelumnya saat diganti;
  ID anggaran tahun lain diabaikan dan bulan dipilih otomatis.
- Tombol **Keluar** tetap di kanan atas dengan ukuran tombol standar.

## Langkah Berikutnya (Usulan)
- Uji coba instalasi bersih di komputer pengguna.
- Tambahkan test untuk alur updater (404, rate limit, unduhan sukses).
- Dokumentasikan panduan unggah rilis berkala dengan `scripts\rilis.ps1`.
