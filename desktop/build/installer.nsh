; ---------------------------------------------------------------------------
; Kustomisasi installer KasBOS (NSIS / electron-builder)
; Bahasa installer: Indonesia (LCID 1057)
; ---------------------------------------------------------------------------
; Pesan bawaan electron-builder (bahasa Inggris) dibuat lebih dulu oleh
; generator; kita menimpa LangString di dalam halaman sambutan agar pasti
; memakai Bahasa Indonesia. Peringatan penggantian LangString dinonaktifkan.
!pragma warning disable 6030

; Terjemahan pesan bawaan electron-builder ke Bahasa Indonesia.
!macro kasbosLangStrings
LangString win7Required 1057 "Sistem operasi minimal Windows 7 atau versi yang lebih baru."
LangString x64WinRequired 1057 "Instalasi memerlukan Windows 64-bit."
LangString appRunning 1057 "${PRODUCT_NAME} sedang berjalan.$\r$\nKlik OK untuk menutup aplikasi, lalu lanjutkan instalasi."
LangString appCannotBeClosed 1057 "${PRODUCT_NAME} tidak dapat ditutup secara otomatis.$\r$\nTutup aplikasi secara manual, lalu klik Coba Lagi."
LangString installing 1057 "Sedang memasang, mohon tunggu..."
LangString areYouSureToUninstall 1057 "Apakah Anda yakin ingin menghapus ${PRODUCT_NAME} dari komputer ini?"
LangString decompressionFailed 1057 "Gagal mengekstrak berkas instalasi. Silakan jalankan kembali installer."
LangString uninstallFailed 1057 "Gagal menghapus berkas aplikasi sebelumnya. Silakan jalankan kembali installer."
LangString appClosing 1057 "Menutup ${PRODUCT_NAME} yang sedang berjalan..."

LangString chooseInstallationOptions 1057 "Pilih Opsi Instalasi"
LangString chooseUninstallationOptions 1057 "Pilih Opsi Penghapusan"
LangString whichInstallationShouldBeRemoved 1057 "Instalasi mana yang akan dihapus?"
LangString whoShouldThisApplicationBeInstalledFor 1057 "Untuk siapa aplikasi ini akan dipasang?"
LangString selectUserMode 1057 "Pilih apakah aplikasi tersedia untuk semua pengguna di komputer ini atau hanya untuk Anda."
LangString whichInstallationRemove 1057 "Aplikasi terpasang untuk semua pengguna dan pengguna tertentu. Pilih instalasi yang akan dihapus."
LangString freshInstallForAll 1057 "Instalasi baru untuk semua pengguna. (memerlukan hak administrator)"
LangString freshInstallForCurrent 1057 "Instalasi baru hanya untuk pengguna saat ini."
LangString onlyForMe 1057 "Hanya untuk &saya"
LangString forAll 1057 "Semua pengguna komputer ini (&semua pengguna)"
LangString loginWithAdminAccount 1057 "Anda perlu masuk dengan akun administrator untuk melanjutkan..."
LangString perUserInstallExists 1057 "Sudah ada instalasi untuk pengguna ini."
LangString perUserInstall 1057 "Terdapat instalasi untuk pengguna ini."
LangString perMachineInstallExists 1057 "Sudah ada instalasi untuk semua pengguna di komputer ini."
LangString perMachineInstall 1057 "Terdapat instalasi untuk semua pengguna di komputer ini."
LangString reinstallUpgrade 1057 "Akan dipasang ulang atau diperbarui."
LangString uninstall 1057 "Akan dihapus."
!macroend

; Halaman sambutan berisi informasi singkat tentang aplikasi.
!macro customWelcomePage
  !insertmacro kasbosLangStrings
  !define MUI_WELCOMEPAGE_TITLE "Selamat Datang di Instalasi KasBOS"
  !define MUI_WELCOMEPAGE_TEXT "KasBOS membantu menyusun Laporan BOS K7B (Register Penutupan Kas) dan K7C (Berita Acara Pemeriksaan Kas) berdasarkan data ARKAS yang tersedia di komputer ini.$\r$\n$\r$\nKasBOS tidak mengubah data ARKAS. Data laporan dan pengaturan disimpan secara terpisah di folder %APPDATA%\KasBOS.$\r$\n$\r$\nPilih Lanjut untuk memulai instalasi."
  !insertmacro MUI_PAGE_WELCOME
!macroend

; Halaman sambutan uninstaller (juga memuat terjemahan pesan Indonesia).
!macro customUnWelcomePage
  !insertmacro kasbosLangStrings
  !define MUI_WELCOMEPAGE_TITLE "Selamat Datang di Penghapusan KasBOS"
  !define MUI_WELCOMEPAGE_TEXT "Proses ini akan menghapus aplikasi KasBOS dari komputer ini.$\r$\n$\r$\nData laporan dan pengaturan di folder %APPDATA%\KasBOS tetap dipertahankan, kecuali Anda memilih untuk menghapus data aplikasi.$\r$\n$\r$\nPilih Lanjut untuk melanjutkan."
  !insertmacro MUI_UNPAGE_WELCOME
!macroend
