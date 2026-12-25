@php
    $referensiK7b = [
        [
            'judul' => 'Panduan Register Penutupan Kas K7b dan K7c serta Cara Pengisian',
            'url' => 'https://id.scribd.com/document/837862994/Form-Kas-Opname-K7b-Dan-K7c-Dan-Cara-Pengisian',
            'catatan' => 'Petunjuk pengisian formulir BOS-K7b: D = saldo awal + penerimaan, K = pengeluaran, A = D - K (Saldo Buku Kas Umum), B = rincian uang kertas + logam + saldo bank, dan Perbedaan = A - B.',
        ],
        [
            'judul' => 'Sistematika Cara Mengerjakan Laporan Keuangan BOS',
            'url' => 'https://belajar-pelajaranku.blogspot.com/2017/10/sistematika-cara-mengerjakan-laporan.html',
            'catatan' => 'Menjelaskan format BOS-K7b sebagai register penutupan kas berisi bukti fisik saldo kas di sekolah (lembar uang kertas dan keping uang logam).',
        ],
    ];
@endphp

<details class="card" id="dasar-referensi-k7b" style="margin-top:16px;">
    <summary style="cursor:pointer;font-weight:700;font-size:15px;color:#0f172a;">
        Dasar Perhitungan &amp; Referensi Formulir BOS-K7b
    </summary>
    <p class="card-sub" style="margin-top:10px;">
        Rumus yang dipakai KasBOS mengikuti formulir resmi <strong>BOS-K7b</strong> (Register Penutupan Kas) dan
        cara pengisiannya, bukan angka karangan. Data diambil dari buku kas umum (BKU) dan tutup buku ARKAS.
    </p>

    <div class="summary-box" style="margin-bottom:14px;">
        <div class="summary-line">
            <span><strong>D &mdash; Jumlah Total Penerimaan</strong></span>
            <span>saldo awal bank + saldo awal tunai + pencairan Dana BOS bulan ini</span>
        </div>
        <div class="summary-line">
            <span><strong>K &mdash; Jumlah Total Pengeluaran</strong></span>
            <span>realisasi belanja bulan ini (uang yang benar-benar dibelanjakan)</span>
        </div>
        <div class="summary-line">
            <span><strong>A &mdash; Saldo Buku</strong></span>
            <span>D &minus; K = saldo akhir bank + saldo akhir tunai</span>
        </div>
        <div class="summary-line">
            <span><strong>B &mdash; Saldo Kas</strong></span>
            <span>sub jumlah uang kertas + sub jumlah uang logam + saldo bank</span>
        </div>
        <div class="summary-line">
            <span><strong>Perbedaan</strong></span>
            <span>A &minus; B; selisih pecahan rupiah di bawah Rp 1 (pembulatan) dianggap nol</span>
        </div>
        <div class="summary-line">
            <span><strong>Pajak &amp; bunga bank</strong></span>
            <span>netral &mdash; diterima lalu disetor kembali dengan jumlah sama, tidak dihitung ganda</span>
        </div>
    </div>

    <div class="section-label">Bahan Referensi</div>
    <ol style="margin:6px 0 12px;padding-left:20px;line-height:1.55;font-size:13px;">
        @foreach ($referensiK7b as $ref)
            <li style="margin-bottom:8px;">
                <a href="{{ $ref['url'] }}" target="_blank" rel="noopener noreferrer"><strong>{{ $ref['judul'] }}</strong></a><br>
                <span class="text-muted">{{ $ref['catatan'] }}</span>
            </li>
        @endforeach
        <li style="margin-bottom:8px;">
            <strong>Contoh cetakan resmi ARKAS &mdash; SDN Toyaning II, Januari 2024</strong><br>
            <span class="text-muted">
                Formulir BOS-K7b: D = Rp 75.440.000, K = Rp 3.411.000, A = B = Rp 72.029.000, Perbedaan = Rp 0.
                Angka A (saldo buku) sama dengan B (rincian kas tunai + saldo bank), bukan hanya saldo bank.
            </span>
        </li>
    </ol>

    <div class="help-box" style="margin-bottom:0;">
        <strong>Catatan tentang template Excel sekolah:</strong>
        Template lama yang mengambil D dari saldo bank saja, K dari tarik tunai, dan A hanya dari saldo bank
        akan menghasilkan A &ne; B karena kas tunai tidak ikut dihitung. KasBOS mengikuti formulir BOS-K7b:
        <strong>A = D &minus; K = saldo bank + saldo tunai</strong>, sehingga bila rincian uang fisik diisi sesuai
        kas tunai sekolah, <strong>A = B dan Perbedaan = 0</strong>.
    </div>
</details>
