(function () {
    'use strict';

    function formatRupiah(value) {
        var n = Math.round(Number(value) || 0);
        var neg = n < 0;
        var s = Math.abs(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return 'Rp ' + (neg ? '-' : '') + s;
    }

    // ------------------------------------------------------------------
    // Ukuran kertas PDF: simpan pilihan terakhir & teruskan ke tautan PDF
    // ------------------------------------------------------------------
    var UKURAN_KEY = 'lapbos_ukuran_kertas';
    var ukuranSelects = document.querySelectorAll('.js-ukuran-kertas');
    var savedUkuran = null;
    try { savedUkuran = window.localStorage.getItem(UKURAN_KEY); } catch (e) { savedUkuran = null; }

    if (savedUkuran) {
        ukuranSelects.forEach(function (sel) {
            if (sel.querySelector('option[value="' + savedUkuran + '"]')) {
                sel.value = savedUkuran;
            }
        });
    }

    function syncUkuranLinks() {
        var value = ukuranSelects.length ? ukuranSelects[0].value : savedUkuran;
        if (!value) return;
        document.querySelectorAll('a[data-ukuran-link]').forEach(function (link) {
            try {
                var u = new URL(link.getAttribute('href'), window.location.href);
                u.searchParams.set('ukuran', value);
                link.setAttribute('href', u.pathname + u.search + u.hash);
            } catch (e) { /* abaikan */ }
        });
    }

    ukuranSelects.forEach(function (sel) {
        sel.addEventListener('change', function () {
            savedUkuran = sel.value;
            try { window.localStorage.setItem(UKURAN_KEY, savedUkuran); } catch (e) { /* abaikan */ }
            ukuranSelects.forEach(function (other) {
                if (other !== sel) other.value = savedUkuran;
            });
            syncUkuranLinks();
        });
    });
    syncUkuranLinks();

    // Auto-submit filter form
    document.querySelectorAll('[data-auto-submit]').forEach(function (el) {
        el.addEventListener('change', function () {
            var form = el.closest('form');
            if (!form) return;
            // Saat tahun diganti, kosongkan sumber dana & bulan agar tidak membawa ID tahun sebelumnya.
            if (el.name === 'tahun') {
                var sumber = form.querySelector('select[name="id_anggaran"]');
                if (sumber) sumber.value = '';
                var bulan = form.querySelector('select[name="bulan"]');
                if (bulan) bulan.value = '';
            }
            form.submit();
        });
    });

    // K7B quick period buttons
    document.querySelectorAll('[data-periode]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var parts = btn.getAttribute('data-periode').split('-');
            var form = document.getElementById('k7b-filter');
            if (!form) return;
            form.querySelector('[name="bulan_dari"]').value = parts[0];
            form.querySelector('[name="bulan_sampai"]').value = parts[1];
            form.submit();
        });
    });

    // Confirm delete
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                e.preventDefault();
            }
        });
    });

    // K7C calculator
    var k7cForm = document.getElementById('k7c-form');
    if (k7cForm) {
        var hitung = function () {
            var total = 0;
            k7cForm.querySelectorAll('input[data-pecahan]').forEach(function (input) {
                var nilai = Number(input.getAttribute('data-pecahan')) || 0;
                var jumlah = Math.max(0, parseInt(input.value, 10) || 0);
                var subtotal = nilai * jumlah;
                total += subtotal;
                var cell = input.closest('tr').querySelector('[data-subtotal]');
                if (cell) cell.textContent = formatRupiah(subtotal);
            });

            var saldoTunai = Number(k7cForm.getAttribute('data-saldo-tunai')) || 0;
            var saldoBank = Number(k7cForm.getAttribute('data-saldo-bank')) || 0;
            var dasarEl = k7cForm.querySelector('input[name="dasar_saldo"]:checked');
            var dasar = dasarEl ? dasarEl.value : 'tunai';
            var buku = dasar === 'bank_tunai' ? saldoTunai + saldoBank : saldoTunai;
            var selisih = total - buku;

            var elBuku = document.getElementById('k7c-saldo-buku');
            if (elBuku) elBuku.textContent = formatRupiah(buku);

            var elFisik = document.getElementById('k7c-jumlah-fisik');
            if (elFisik) elFisik.textContent = formatRupiah(total);

            var elSelisih = document.getElementById('k7c-selisih');
            if (elSelisih) {
                elSelisih.textContent = formatRupiah(selisih);
                elSelisih.classList.remove('text-success', 'text-danger', 'text-muted');
                if (Math.abs(selisih) < 1) {
                    elSelisih.classList.add('text-success');
                } else {
                    elSelisih.classList.add('text-danger');
                }
            }

            var note = document.getElementById('k7c-selisih-note');
            if (note) {
                note.textContent = Math.abs(selisih) < 1
                    ? 'Saldo sesuai (tidak ada selisih).'
                    : 'Terdapat selisih ' + formatRupiah(Math.abs(selisih)) + '. Jelaskan pada kolom keterangan.';
            }
        };

        k7cForm.addEventListener('input', hitung);
        k7cForm.addEventListener('change', hitung);
        hitung();
    }

    // K7B formulir calculator (rincian uang fisik + selisih)
    var k7bForm = document.getElementById('k7b-formulir-form');
    if (k7bForm) {
        var hitungK7b = function () {
            var totalKertas = 0;
            var totalLogam = 0;

            k7bForm.querySelectorAll('input[data-k7b-pecahan]').forEach(function (input) {
                var nilai = Number(input.getAttribute('data-k7b-pecahan')) || 0;
                var jenis = input.getAttribute('data-k7b-jenis');
                var jumlah = Math.max(0, parseInt(input.value, 10) || 0);
                var subtotal = nilai * jumlah;

                if (jenis === 'logam') { totalLogam += subtotal; } else { totalKertas += subtotal; }

                var row = input.closest('tr');
                var cell = row ? row.querySelector('[data-k7b-subtotal]') : null;
                if (cell) cell.textContent = formatRupiah(subtotal);
            });

            var bank = Number(k7bForm.getAttribute('data-saldo-bank')) || 0;
            var saldoBuku = Number(k7bForm.getAttribute('data-saldo-buku')) || 0;
            var jumlahKas = totalKertas + totalLogam + bank;
            var perbedaan = saldoBuku - jumlahKas;
            if (Math.abs(perbedaan) < 1) { perbedaan = 0; }

            var setText = function (selector, text) {
                var el = k7bForm.querySelector(selector);
                if (el) el.textContent = text;
            };
            setText('[data-k7b-sub-kertas]', formatRupiah(totalKertas));
            setText('[data-k7b-sub-logam]', formatRupiah(totalLogam));
            setText('[data-k7b-jumlah]', formatRupiah(jumlahKas));
            var elPerbedaan = k7bForm.querySelector('[data-k7b-perbedaan]');
            if (elPerbedaan) {
                elPerbedaan.textContent = formatRupiah(perbedaan);
                elPerbedaan.classList.remove('text-success', 'text-danger', 'text-muted');
                elPerbedaan.classList.add(Math.abs(perbedaan) < 1 ? 'text-success' : 'text-danger');
            }
            var elSaldoKas = document.getElementById('k7b-saldo-kas');
            if (elSaldoKas) elSaldoKas.textContent = formatRupiah(jumlahKas);

            // Penjelasan perbedaan: otomatis mengikuti selisih, tetapi tetap bisa diedit manual.
            var elPenjelasan = k7bForm.querySelector('[data-k7b-penjelasan]');
            var autoText = Math.abs(perbedaan) < 1
                ? 'Tidak ada perbedaan antara Saldo Buku dan Saldo Kas.'
                : 'Terdapat perbedaan sebesar ' + formatRupiah(Math.abs(perbedaan)) + ' antara Saldo Buku dan Saldo Kas.';
            if (elPenjelasan) {
                elPenjelasan.setAttribute('data-auto-default', autoText);
                if (elPenjelasan.getAttribute('data-auto') !== '0') {
                    elPenjelasan.value = autoText;
                }
            }
        };

        var penjelasanInput = k7bForm.querySelector('[data-k7b-penjelasan]');
        if (penjelasanInput) {
            penjelasanInput.addEventListener('input', function () {
                var autoText = penjelasanInput.getAttribute('data-auto-default') || '';
                penjelasanInput.setAttribute('data-auto', penjelasanInput.value.trim() === autoText ? '1' : '0');
            });
        }

        var tombolAuto = document.getElementById('k7b-auto-penjelasan');
        if (tombolAuto && penjelasanInput) {
            tombolAuto.addEventListener('click', function () {
                penjelasanInput.setAttribute('data-auto', '1');
                penjelasanInput.value = penjelasanInput.getAttribute('data-auto-default') || '';
                penjelasanInput.focus();
            });
        }

        k7bForm.addEventListener('input', hitungK7b);
        k7bForm.addEventListener('change', hitungK7b);
        hitungK7b();
    }

    // ------------------------------------------------------------------
    // Pembaruan aplikasi (Electron IPC, hanya di aplikasi desktop)
    // ------------------------------------------------------------------
    var updateWidgets = Array.prototype.slice.call(document.querySelectorAll('[data-update-widget]'));
    var updateApi = window.kasbos || window.lapbos || {};
    var updateSupported = typeof updateApi.checkUpdate === 'function';
    var updateBusy = false;
    var latestInfo = null;

    var eachUpdateWidget = function (fn) {
        updateWidgets.forEach(function (widget) { fn(widget); });
    };
    var setUpdateStatus = function (text) {
        eachUpdateWidget(function (widget) {
            var el = widget.querySelector('[data-update-status]');
            if (el) el.textContent = text;
        });
    };
    var setUpdateButtons = function (disabled) {
        eachUpdateWidget(function (widget) {
            var btnCek = widget.querySelector('[data-update-check]');
            var btnPasang = widget.querySelector('[data-update-install]');
            if (btnCek) btnCek.disabled = disabled;
            if (btnPasang) btnPasang.disabled = disabled;
        });
    };
    var stageLabels = {
        checking: 'Memeriksa pembaruan...',
        available: 'Pembaruan tersedia',
        'up-to-date': 'Aplikasi sudah versi terbaru',
        downloading: 'Mengunduh installer...',
        verifying: 'Memeriksa keamanan berkas...',
        'backing-up': 'Mencadangkan data sebelum pembaruan...',
        installing: 'Memasang pembaruan...',
        done: 'Selesai dipasang',
        failed: 'Pembaruan belum berhasil'
    };

    var renderUpdateInfo = function (info) {
        latestInfo = info;
        var dapatDipasang = !!(info.available && info.asset && info.asset.sha256);
        eachUpdateWidget(function (widget) {
            var elLokal = widget.querySelector('[data-update-local]');
            var elRemote = widget.querySelector('[data-update-remote]');
            var elCatatan = widget.querySelector('[data-update-notes]');
            var btnPasang = widget.querySelector('[data-update-install]');
            if (elLokal) elLokal.textContent = info.currentVersion || '-';
            if (elRemote) elRemote.textContent = info.latestVersion || '-';
            if (elCatatan) {
                elCatatan.textContent = info.notes || (info.available ? 'Pembaruan siap diunduh dan dipasang.' : '');
            }
            if (btnPasang) {
                btnPasang.style.display = dapatDipasang ? '' : 'none';
                btnPasang.textContent = dapatDipasang ? 'Unduh & Pasang versi ' + (info.latestVersion || '') : 'Unduh & Pasang Pembaruan';
            }
        });
        if (info.available && !dapatDipasang) {
            setUpdateStatus('Pembaruan tersedia, tetapi berkasnya belum siap dipasang.');
        } else {
            setUpdateStatus(info.available ? 'Pembaruan tersedia' : 'Aplikasi sudah versi terbaru');
        }
    };

    var checkForUpdate = function () {
        if (!updateSupported) {
            setUpdateStatus('Pembaruan otomatis hanya tersedia saat KasBOS dijalankan sebagai aplikasi desktop.');
            return;
        }
        if (updateBusy) return;
        updateBusy = true;
        setUpdateButtons(true);
        setUpdateStatus('Memeriksa pembaruan...');
        updateApi.checkUpdate().then(function (res) {
            updateBusy = false;
            if (!res || !res.ok) {
                setUpdateStatus((res && res.error) || 'Pembaruan belum dapat diperiksa. Silakan coba lagi.');
                setUpdateButtons(false);
                return;
            }
            renderUpdateInfo(res.data || {});
            setUpdateButtons(false);
        }).catch(function (err) {
            updateBusy = false;
            setUpdateStatus((err && err.message) || 'Pembaruan belum dapat diperiksa. Silakan coba lagi.');
            setUpdateButtons(false);
        });
    };

    var installUpdate = function () {
        if (!latestInfo || !latestInfo.available) return;
        var pesan = 'Aplikasi akan ditutup sementara untuk memasang versi ' + (latestInfo.latestVersion || 'baru') +
            '.\n\nSemua data lokal (laporan, pengaturan, logo) tetap dipertahankan.\nLanjutkan?';
        if (!window.confirm(pesan)) return;
        setUpdateButtons(true);
        setUpdateStatus('Mengunduh installer...');
        updateApi.installUpdate().then(function (res) {
            if (!res || !res.ok) {
                setUpdateStatus((res && res.error) || 'Pembaruan belum dapat dipasang. Silakan coba lagi.');
                setUpdateButtons(false);
                return;
            }
            setUpdateStatus('Memasang pembaruan...');
        }).catch(function (err) {
            setUpdateStatus((err && err.message) || 'Pembaruan belum dapat dipasang. Silakan coba lagi.');
            setUpdateButtons(false);
        });
    };

    if (updateWidgets.length) {
        updateWidgets.forEach(function (widget) {
            var panel = widget.querySelector('[data-update-panel]');
            var unsupported = widget.querySelector('[data-update-unsupported]');
            if (!panel || !unsupported) return;
            if (!updateSupported) {
                unsupported.style.display = '';
                panel.style.display = 'none';
                return;
            }
            unsupported.style.display = 'none';
            panel.style.display = '';
            var btnCek = widget.querySelector('[data-update-check]');
            var btnPasang = widget.querySelector('[data-update-install]');
            if (btnCek) btnCek.addEventListener('click', checkForUpdate);
            if (btnPasang) btnPasang.addEventListener('click', installUpdate);
        });

        if (updateSupported && typeof updateApi.onUpdateProgress === 'function') {
            updateApi.onUpdateProgress(function (p) {
                if (!p) return;
                var label = stageLabels[p.stage] || p.stage || '';
                if (p.stage === 'downloading' && typeof p.percent === 'number') {
                    label = 'Mengunduh installer... ' + p.percent + '%';
                }
                if (p.latestVersion) {
                    eachUpdateWidget(function (widget) {
                        var elRemote = widget.querySelector('[data-update-remote]');
                        if (elRemote) elRemote.textContent = p.latestVersion;
                    });
                }
                if (label) setUpdateStatus(label);
            });
        }

        if (updateSupported && typeof updateApi.getUpdateStatus === 'function') {
            updateApi.getUpdateStatus().then(function (res) {
                if (!res || !res.ok) return;
                var data = res.data || {};
                var st = data.status;
                eachUpdateWidget(function (widget) {
                    var elLokal = widget.querySelector('[data-update-local]');
                    var elRemote = widget.querySelector('[data-update-remote]');
                    if (elLokal) elLokal.textContent = data.currentVersion || '-';
                    if (elRemote && data.currentVersion) elRemote.textContent = data.currentVersion;
                    if (st && st.latestVersion && elRemote) elRemote.textContent = st.latestVersion;
                });
                if (st && st.stage) {
                    if (st.stage === 'done') {
                        setUpdateStatus('Pembaruan versi ' + (st.version || '') + ' berhasil dipasang.');
                    } else if (st.stage === 'failed') {
                        setUpdateStatus(st.message || 'Pembaruan belum berhasil. Silakan coba lagi.');
                    } else if (st.stage === 'up-to-date') {
                        setUpdateStatus('Aplikasi sudah versi terbaru');
                    } else {
                        setUpdateStatus(stageLabels[st.stage] || st.stage);
                    }
                }
            }).catch(function () { /* abaikan */ });
        }
    }

    // Dialog pembaruan global (tombol di sidebar)
    var updateModal = document.getElementById('update-modal');
    var closeUpdateModal = function () {
        if (!updateModal) return;
        updateModal.hidden = true;
        document.body.classList.remove('modal-open');
    };
    var openUpdateModal = function () {
        if (!updateModal) return;
        updateModal.hidden = false;
        document.body.classList.add('modal-open');
        checkForUpdate();
    };
    document.querySelectorAll('[data-open-update]').forEach(function (btn) {
        btn.addEventListener('click', openUpdateModal);
    });
    if (updateModal) {
        updateModal.querySelectorAll('[data-close-update]').forEach(function (btn) {
            btn.addEventListener('click', closeUpdateModal);
        });
        updateModal.addEventListener('click', function (e) {
            if (e.target === updateModal) closeUpdateModal();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !updateModal.hidden) closeUpdateModal();
        });
    }

    // ------------------------------------------------------------------
    // Backup, pemulihan, diagnostik & ekspor log (Electron IPC)
    // ------------------------------------------------------------------
    var maintenanceApi = updateApi;
    var formatBytes = function (bytes) {
        var n = Number(bytes) || 0;
        if (n < 1024) return n + ' B';
        if (n < 1024 * 1024) return (n / 1024).toFixed(1).replace('.', ',') + ' KB';
        return (n / (1024 * 1024)).toFixed(1).replace('.', ',') + ' MB';
    };
    var formatWaktu = function (iso) {
        if (!iso) return '-';
        try {
            return new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
        } catch (e) {
            return iso;
        }
    };
    var setUpMaintenance = function (widget, supported) {
        if (!widget) return false;
        var unsupported = widget.querySelector('[data-desktop-only]');
        var panel = widget.querySelector('[data-maintenance-panel]');
        if (!panel) return false;
        if (!supported) {
            if (unsupported) unsupported.style.display = '';
            panel.style.display = 'none';
            return false;
        }
        if (unsupported) unsupported.style.display = 'none';
        panel.style.display = '';
        return true;
    };

    // Backup & Pulihkan
    var backupWidget = document.querySelector('[data-backup-widget]');
    var backupSupported = typeof maintenanceApi.createBackup === 'function' && typeof maintenanceApi.restoreBackup === 'function';
    if (setUpMaintenance(backupWidget, backupSupported)) {
        var backupStatusEl = backupWidget.querySelector('[data-backup-status]');
        var backupDbEl = backupWidget.querySelector('[data-backup-db-info]');
        var backupLastEl = backupWidget.querySelector('[data-backup-last]');
        var btnBackupCreate = backupWidget.querySelector('[data-backup-create]');
        var btnBackupRestore = backupWidget.querySelector('[data-backup-restore]');
        var setBackupStatus = function (text) {
            if (backupStatusEl) backupStatusEl.textContent = text;
        };
        var setBackupBusy = function (busy) {
            if (btnBackupCreate) btnBackupCreate.disabled = busy;
            if (btnBackupRestore) btnBackupRestore.disabled = busy;
        };
        var refreshBackupInfo = function () {
            if (typeof maintenanceApi.getBackupInfo !== 'function') return;
            maintenanceApi.getBackupInfo().then(function (res) {
                if (!res || !res.ok) return;
                var data = res.data || {};
                if (backupDbEl) {
                    backupDbEl.textContent = data.dbExists ? formatBytes(data.dbSize) : 'tidak ditemukan';
                }
                if (backupLastEl) {
                    backupLastEl.textContent = data.lastBackup
                        ? data.lastBackup.name + ' · ' + formatWaktu(data.lastBackup.modifiedAt)
                        : 'belum ada';
                }
            }).catch(function () { /* abaikan */ });
        };

        if (btnBackupCreate) {
            btnBackupCreate.addEventListener('click', function () {
                setBackupBusy(true);
                setBackupStatus('Menyiapkan backup...');
                maintenanceApi.createBackup().then(function (res) {
                    setBackupBusy(false);
                    if (!res || !res.ok) {
                        setBackupStatus((res && res.error) || 'Backup belum berhasil dibuat.');
                        return;
                    }
                    var data = res.data || {};
                    if (data.canceled) {
                        setBackupStatus('Pembuatan backup dibatalkan.');
                        return;
                    }
                    var nama = String(data.path || '').split(/[\\/]/).pop();
                    setBackupStatus('Backup tersimpan: ' + nama + ' (' + formatBytes(data.size) + ')');
                    refreshBackupInfo();
                }).catch(function (err) {
                    setBackupBusy(false);
                    setBackupStatus((err && err.message) || 'Backup belum berhasil dibuat.');
                });
            });
        }

        if (btnBackupRestore) {
            btnBackupRestore.addEventListener('click', function () {
                setBackupBusy(true);
                setBackupStatus('Memeriksa berkas backup...');
                maintenanceApi.restoreBackup().then(function (res) {
                    if (!res || !res.ok) {
                        setBackupBusy(false);
                        setBackupStatus((res && res.error) || 'Backup belum berhasil dipulihkan.');
                        return;
                    }
                    var data = res.data || {};
                    if (data.canceled) {
                        setBackupBusy(false);
                        setBackupStatus('Pemulihan dibatalkan.');
                        return;
                    }
                    setBackupStatus('Backup berhasil dipulihkan. Aplikasi akan dimulai ulang...');
                }).catch(function (err) {
                    setBackupBusy(false);
                    setBackupStatus((err && err.message) || 'Backup belum berhasil dipulihkan.');
                });
            });
        }

        refreshBackupInfo();
    }

    // Diagnostik & Ekspor Log
    var diagWidget = document.querySelector('[data-diagnostics-widget]');
    var diagSupported = typeof maintenanceApi.getDiagnostics === 'function' && typeof maintenanceApi.exportLogs === 'function';
    if (setUpMaintenance(diagWidget, diagSupported)) {
        var diagVersionEl = diagWidget.querySelector('[data-diag-version]');
        var diagSystemEl = diagWidget.querySelector('[data-diag-system]');
        var diagDbEl = diagWidget.querySelector('[data-diag-db]');
        var diagLogsEl = diagWidget.querySelector('[data-diag-logs]');
        var diagStatusEl = diagWidget.querySelector('[data-diag-status]');
        var btnDiagExport = diagWidget.querySelector('[data-diag-export]');
        var setDiagStatus = function (text) {
            if (diagStatusEl) diagStatusEl.textContent = text;
        };

        if (typeof maintenanceApi.getDiagnostics === 'function') {
            maintenanceApi.getDiagnostics().then(function (res) {
                if (!res || !res.ok) return;
                var data = res.data || {};
                if (diagVersionEl) diagVersionEl.textContent = data.currentVersion || '-';
                if (diagSystemEl) {
                    var osLabel = data.platform === 'win32' ? 'Windows' : (data.platform || '');
                    diagSystemEl.textContent = osLabel + ' ' + (data.arch || '');
                }
                if (diagDbEl) diagDbEl.textContent = data.dbExists ? formatBytes(data.dbSize) : 'tidak ditemukan';
                if (diagLogsEl) {
                    var logs = data.logs || [];
                    var total = logs.reduce(function (sum, item) { return sum + (Number(item.size) || 0); }, 0);
                    diagLogsEl.textContent = logs.length ? logs.length + ' berkas (' + formatBytes(total) + ')' : 'belum ada';
                }
            }).catch(function () { /* abaikan */ });
        }

        if (btnDiagExport) {
            btnDiagExport.addEventListener('click', function () {
                btnDiagExport.disabled = true;
                setDiagStatus('Menyiapkan berkas diagnostik...');
                maintenanceApi.exportLogs().then(function (res) {
                    btnDiagExport.disabled = false;
                    if (!res || !res.ok) {
                        setDiagStatus((res && res.error) || 'Berkas diagnostik belum berhasil dibuat.');
                        return;
                    }
                    var data = res.data || {};
                    if (data.canceled) {
                        setDiagStatus('Ekspor dibatalkan.');
                        return;
                    }
                    var nama = String(data.path || '').split(/[\\/]/).pop();
                    setDiagStatus('Berkas tersimpan: ' + nama + ' (' + formatBytes(data.size) + ')');
                }).catch(function (err) {
                    btnDiagExport.disabled = false;
                    setDiagStatus((err && err.message) || 'Berkas diagnostik belum berhasil dibuat.');
                });
            });
        }
    }
})();
