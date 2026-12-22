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
            if (form) form.submit();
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
                if (Math.abs(selisih) < 0.5) {
                    elSelisih.classList.add('text-success');
                } else {
                    elSelisih.classList.add('text-danger');
                }
            }

            var note = document.getElementById('k7c-selisih-note');
            if (note) {
                note.textContent = Math.abs(selisih) < 0.5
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
                elPerbedaan.classList.add(Math.abs(perbedaan) < 0.5 ? 'text-success' : 'text-danger');
            }
            var elSaldoKas = document.getElementById('k7b-saldo-kas');
            if (elSaldoKas) elSaldoKas.textContent = formatRupiah(jumlahKas);

            // Penjelasan perbedaan: otomatis mengikuti selisih, tetapi tetap bisa diedit manual.
            var elPenjelasan = k7bForm.querySelector('[data-k7b-penjelasan]');
            var autoText = Math.abs(perbedaan) < 0.5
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
    var updatePanel = document.getElementById('update-panel');
    var updateUnsupported = document.getElementById('update-belum-tersedia');
    if (updatePanel && updateUnsupported) {
        var api = window.kasbos || window.lapbos || {};
        if (typeof api.checkUpdate !== 'function') {
            updateUnsupported.style.display = '';
        } else {
            updatePanel.style.display = '';
            var elLokal = document.getElementById('update-versi-lokal');
            var elRemote = document.getElementById('update-versi-remote');
            var elStatus = document.getElementById('update-status-teks');
            var elCatatan = document.getElementById('update-catatan');
            var btnCek = document.getElementById('btn-cek-update');
            var btnPasang = document.getElementById('btn-pasang-update');
            var latestInfo = null;

            var setUpdateStatus = function (text) {
                if (elStatus) elStatus.textContent = text;
            };
            var setUpdateButtons = function (disabled) {
                if (btnCek) btnCek.disabled = disabled;
                if (btnPasang) btnPasang.disabled = disabled;
            };
            var stageLabels = {
                checking: 'Memeriksa pembaruan...',
                available: 'Pembaruan tersedia',
                'up-to-date': 'Aplikasi sudah versi terbaru',
                downloading: 'Mengunduh installer...',
                verifying: 'Memeriksa keamanan berkas...',
                installing: 'Memasang pembaruan...',
                done: 'Selesai dipasang',
                failed: 'Pembaruan belum berhasil'
            };

            if (typeof api.onUpdateProgress === 'function') {
                api.onUpdateProgress(function (p) {
                    if (!p) return;
                    var label = stageLabels[p.stage] || p.stage || '';
                    if (p.stage === 'downloading' && typeof p.percent === 'number') {
                        label = 'Mengunduh installer... ' + p.percent + '%';
                    }
                    if (p.latestVersion) {
                        if (elRemote) elRemote.textContent = p.latestVersion;
                    }
                    if (label) setUpdateStatus(label);
                });
            }

            var renderUpdateInfo = function (info) {
                latestInfo = info;
                if (elLokal) elLokal.textContent = info.currentVersion || '-';
                if (elRemote) elRemote.textContent = info.latestVersion || '-';
                if (elCatatan) {
                    elCatatan.textContent = info.notes || (info.available ? 'Pembaruan siap diunduh dan dipasang.' : '');
                }
                var dapatDipasang = !!(info.available && info.asset && info.asset.sha256);
                if (btnPasang) {
                    btnPasang.style.display = dapatDipasang ? '' : 'none';
                    btnPasang.textContent = dapatDipasang ? 'Unduh & Pasang versi ' + (info.latestVersion || '') : 'Unduh & Pasang Pembaruan';
                }
                if (info.available && !dapatDipasang) {
                    setUpdateStatus('Pembaruan tersedia, tetapi berkasnya belum siap dipasang.');
                } else {
                    setUpdateStatus(info.available ? 'Pembaruan tersedia' : 'Aplikasi sudah versi terbaru');
                }
            };

            if (typeof api.getUpdateStatus === 'function') {
                api.getUpdateStatus().then(function (res) {
                    if (!res || !res.ok) return;
                    var data = res.data || {};
                    if (elLokal) elLokal.textContent = data.currentVersion || '-';
                    if (elRemote && data.currentVersion) elRemote.textContent = data.currentVersion;
                    var st = data.status;
                    if (st && st.latestVersion && elRemote) elRemote.textContent = st.latestVersion;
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

            if (btnCek) {
                btnCek.addEventListener('click', function () {
                    setUpdateButtons(true);
                    setUpdateStatus('Memeriksa pembaruan...');
                    api.checkUpdate().then(function (res) {
                        if (!res || !res.ok) {
                            setUpdateStatus((res && res.error) || 'Pembaruan belum dapat diperiksa. Silakan coba lagi.');
                            setUpdateButtons(false);
                            return;
                        }
                        renderUpdateInfo(res.data || {});
                        setUpdateButtons(false);
                    }).catch(function (err) {
                        setUpdateStatus((err && err.message) || 'Pembaruan belum dapat diperiksa. Silakan coba lagi.');
                        setUpdateButtons(false);
                    });
                });
            }

            if (btnPasang) {
                btnPasang.addEventListener('click', function () {
                    if (!latestInfo || !latestInfo.available) return;
                    var pesan = 'Aplikasi akan ditutup sementara untuk memasang versi ' + (latestInfo.latestVersion || 'baru') +
                        '.\n\nSemua data lokal (laporan, pengaturan, logo) tetap dipertahankan.\nLanjutkan?';
                    if (!window.confirm(pesan)) return;
                    setUpdateButtons(true);
                    setUpdateStatus('Mengunduh installer...');
                    api.installUpdate().then(function (res) {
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
                });
            }
        }
    }
})();
