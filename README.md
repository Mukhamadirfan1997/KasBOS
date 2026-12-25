# KasBOS — Laporan BOS K7B & K7C

KasBOS adalah aplikasi desktop Windows untuk membantu menyusun **K7B (Register Penutupan Kas)** dan **K7C (Berita Acara Pemeriksaan Kas)** berdasarkan data **ARKAS** (`%APPDATA%\Arkas\arkas.db`) yang tersedia di komputer. KasBOS terhubung ke data ARKAS dalam mode aman (SQLCipher melalui PHP FFI) sehingga isi data ARKAS tidak pernah diubah.

## Fitur

- **Login ARKAS** — verifikasi email + password (MD5) ke tabel `pengguna` di `arkas.db` (`status_approval = 1`, `soft_delete = 0`). Sesi terikat pada identitas database sekolah; bila `arkas.db` diganti dengan sekolah lain, sesi otomatis berakhir.
- **K7B — Register Penutupan Kas**
  - Pilih tahun, sumber dana (memilih revisi anggaran paling lengkap), dan rentang bulan (triwulan / semester / setahun).
  - Saldo awal & akhir bank/tunai diambil dari `aktivasi_bku`; penerimaan (Pencairan Dana BOS murni dari `Terima Dana BOS`) & pengeluaran (realisasi belanja nyata) dihitung dari transaksi `kas_umum` per `id_ref_bku`; pajak & bunga yang netral tidak dihitung. Urutan kolom register: Pencairan Dana BOS, Tarik Tunai, Saldo Bank, Realisasi Belanja, Kas Tunai, Jumlah Pecahan, Selisih, Status.
  - Formulir BOS-K7b memakai saldo berjalan: Jumlah Total Penerimaan = saldo awal bulan (bank + tunai) + pencairan bulan itu, Jumlah Total Pengeluaran = realisasi belanja, sehingga D - K = Saldo Buku.
  - Selisih pecahan rupiah di bawah Rp 1 (pembulatan) dianggap nol.
  - Panel **Dasar Perhitungan & Referensi Formulir BOS-K7b** di halaman K7B/K7C memuat rumus D/K/A/B/Perbedaan beserta tautan panduan resmi dan contoh cetakan ARKAS.
  - Validasi otomatis: selisih perubahan saldo ditandai **Cocok / Periksa**.
  - Catatan per bulan tersimpan lokal, cetak PDF A4 landscape dengan kop dan blok tanda tangan.
- **K7C — Berita Acara Pemeriksaan Kas**
  - Saldo menurut buku dari ARKAS: pilihan **Kas Tunai** (default) atau **Bank + Tunai**.
  - Input rincian uang fisik per pecahan (kertas & logam), total dan selisih dihitung otomatis.
  - Riwayat pemeriksaan tersimpan lokal (SQLite di `%APPDATA%\KasBOS`), bisa diedit, dihapus, dan dicetak PDF A4 portrait.
  - Setelah disimpan, muncul halaman konfirmasi dengan tombol buka/unduh PDF.
- **Cetak PDF di dalam aplikasi** — tautan PDF terbuka pada jendela anak Electron (sesi login ikut terbawa) sehingga dapat langsung dicetak atau diunduh tanpa membuka browser.
- **Pengaturan** — konfigurasi laporan (ukuran kertas, penanda tangan, tempat tanda tangan, logo sekolah, riwayat SK). Diagnosa koneksi ARKAS dan passphrase manual disembunyikan di balik **Area Pengembang** (sandi default `kasbos-dev`, dapat diubah lewat env `KASBOS_DEV_PASSWORD`).
- **Pembaruan Aplikasi** - tombol **Periksa Pembaruan** di sidebar (menu Sistem) dan kartu Pembaruan Aplikasi di halaman Pengaturan memeriksa ketersediaan rilis baru KasBOS, mengunduh installer, memverifikasi SHA-256, mencadangkan data lokal terlebih dahulu, lalu menjalankan installer senyap dan membuka ulang aplikasi. Peluncur installer dijalankan terpisah dari proses aplikasi agar tetap berjalan setelah jendela ditutup. Repo rilis: `Mukhamadirfan1997/KasBOS` (diatur di `desktop/package.json` → `kasbos.updateRepo` atau env `KASBOS_UPDATE_REPO`). Untuk menyiapkan berkas rilis jalankan `scripts\rilis.ps1` setelah build; skrip membuat `dist\kasbos-update.json` dan `dist\KASBOS-SHA256SUMS.txt` untuk diunggah bersama installer ke GitHub Releases. Manifest memakai `kasbos-update.json` (schema 1, `core`, `assets.core.name/sha256/size`); mode legacy memakai `KasBOS-Setup-*.exe` + `KASBOS-SHA256SUMS.txt`.
- **Backup & Pulihkan Data** — kartu di Pengaturan (juga tautan sidebar **Backup & Diagnostik**) membuat berkas backup ZIP berisi database lokal, logo, storage aplikasi, dan `app.key`; dapat dipulihkan kembali dengan pencadangan otomatis sebelum pemulihan dan restart aplikasi. Backup otomatis juga dibuat sebelum pembaruan aplikasi (5 berkas terakhir disimpan di `%APPDATA%\KasBOS\backups`). Data ARKAS tidak ikut dicadangkan.
- **Diagnostik & Ekspor Log** — ringkasan versi aplikasi, sistem, ukuran database lokal, dan berkas log; tombol **Ekspor Log & Diagnostik** menghasilkan ZIP berisi `ui.log`, `php.log`, `migrate.log`, log Laravel, dan ringkasan diagnostik dengan nilai sensitif disensor otomatis.
- **Login** - pengguna masuk dengan email dan password akun ARKAS. Kredensial diverifikasi ke tabel `pengguna` di `arkas.db` (password MD5, `status_approval = 1`, `soft_delete = 0`), lalu sesi lokal dibuat dan diikat ke identitas database sekolah.

- **Installer** — dibuat dengan nama `dist\KasBOS-Setup-<versi>.exe`, ikon aplikasi diambil dari `icons\icon.ico` (dibuat dari logo KasBOS lewat `scripts\make-icons.ps1`), dan seluruh tampilan installer berbahasa Indonesia dengan halaman sambutan berisi info singkat aplikasi (`desktop\build\installer.nsh`).

## Struktur proyek

```
backend/        Aplikasi Laravel 13 (controller, repository ARKAS, view Blade, PDF dompdf)
desktop/        Pembungkus Electron (main.cjs, preload.cjs, konfigurasi electron-builder)
scripts/        build.ps1 — menyiapkan runtime PHP portabel & membangun installer
dist/           Hasil installer (KasBOS-Setup-<versi>.exe)
PEDOMAN PROJEK-ARKAS/   Dokumen referensi integrasi ARKAS
```

## Menjalankan saat pengembangan

Prasyarat: PHP 8.3+ dengan ekstensi `ffi`, `openssl`, `pdo_sqlite`, `mbstring`, `fileinfo`, `gd`, `dom`, `xml`, `zip`; Composer; Node.js 20+; ARKAS Desktop terpasang dan pernah dibuka.

```powershell
# Backend (contoh memakai PHP runtime yang sudah memiliki FFI)
cd backend
php artisan migrate --force
php artisan serve --host=127.0.0.1 --port=8000

# Desktop (Electron)
cd desktop
npm install
npm start
```

`desktop/main.cjs` saat mode pengembangan mencari PHP di `KASBOS_PHP`, lalu `desktop\php-runtime\php.exe`. Electron akan menyalin backend ke `%APPDATA%\KasBOS\app` hanya pada mode terpasang (data lama di `%APPDATA%\LAPBOS` dipindahkan otomatis bila ada).

## Membangun installer

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\build.ps1
```

Skrip akan:

1. Mengunduh PHP NTS x64 portabel dari windows.php.net ke `.cache\` lalu mengekstraknya ke `desktop\php-runtime` dengan `php.ini` yang mengaktifkan `ffi.enable=1` dan ekstensi yang dibutuhkan.
2. Memasang dependensi Node (`electron`, `electron-builder`).
3. Menjalankan `electron-builder` sehingga installer NSIS muncul di `dist\KasBOS-Setup-<versi>.exe`.

Opsi: `-PhpVersion 8.5.14`, `-SkipPhp` (pakai runtime yang sudah ada), `-SkipNpmInstall`.

Skrip build otomatis menutup aplikasi KasBOS yang sedang berjalan dan membersihkan `dist\win-unpacked` sebelum memaketkan ulang, karena `win-unpacked\KasBOS.exe` tidak bisa ditimpa selama aplikasi masih terbuka.

## Data lokal (di komputer pengguna)

Saat aplikasi terpasang dijalankan, seluruh data lokal berada di `%APPDATA%\KasBOS`:

| Lokasi | Isi |
| --- | --- |
| `app\` | Salinan backend Laravel yang writable (diperbarui otomatis saat versi aplikasi naik) |
| `app\database\database.sqlite` | Database lokal: `pemeriksaan_kas`, `rincian_pecahan`, `k7b_catatan`, `app_settings`, `users` |
| `app\public\uploads\logo-sekolah.*` | Logo kop laporan (opsional) |
| `app.key` | APP_KEY Laravel untuk enkripsi sesi/passphrase |
| `logs\php.log`, `logs\migrate.log` | Log runtime PHP dan migrasi |
| `logs\ui.log` | Log jendela aplikasi (berguna bila layar tampak kosong) |
| `backups\*.zip` | Backup data lokal (manual dan backup otomatis sebelum pembaruan/pemulihan) |

Database ARKAS tetap dibaca dari `%APPDATA%\Arkas\arkas.db` dan tidak pernah disalin atau dimodifikasi.

## Keamanan & batasan

- Koneksi ke ARKAS hanya mengizinkan perintah `SELECT`, `PRAGMA`, dan `EXPLAIN` (ditegakkan di `ArkasClient`).
- Passphrase database ARKAS tidak pernah ditulis ke log, tidak pernah dikembalikan ke tampilan, dan bila di-override disimpan terenkripsi (Windows DPAPI).
- Runtime PHP yang didistribusikan adalah unduhan resmi dari php.net.
- Satu instalasi melayani satu sekolah (mengikuti `arkas.db` yang terpasang). Pembaruan aplikasi dilakukan manual dari halaman Pengaturan (unduh installer resmi, verifikasi SHA-256, lalu pasang).

## Pengujian

```powershell
cd backend
php artisan test --filter=LaporanFlowTest
```

Test integrasi menggunakan data ARKAS asli tanpa mengubahnya, dan otomatis dilewati bila ARKAS tidak terpasang.
