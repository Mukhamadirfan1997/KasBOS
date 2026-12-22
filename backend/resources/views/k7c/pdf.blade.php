<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>K7C — Berita Acara Pemeriksaan Kas</title>
    <style>
        @page { margin: 1.55cm 1.9cm 1.2cm 1.9cm; }
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10.2pt; color: #000; margin: 0; line-height: 1.3; }
        table { border-collapse: collapse; }
        .form-code { text-align: right; font-weight: bold; font-size: 9.6pt; text-transform: uppercase; letter-spacing: .2pt; }
        .title { text-align: center; font-weight: bold; font-size: 12pt; text-transform: uppercase; margin: 4pt 0 16pt; letter-spacing: .2pt; }
        p { margin: 0 0 9pt; text-align: justify; }
        p.mb-0 { margin-bottom: 0; }
        table.identitas { margin: 0 0 9pt 34pt; }
        table.identitas.identitas-first { margin-bottom: 0; }
        table.identitas td { padding: 0.8pt 0; vertical-align: top; }
        table.identitas td.lbl { width: 64pt; }
        table.identitas td.colon { width: 12pt; }
        table.rincian { width: 100%; margin: 3pt 0 10pt; }
        table.rincian td { padding: 1.4pt 0; vertical-align: top; }
        table.rincian td.lbl { width: 50%; }
        table.rincian td.rp { width: 6%; white-space: nowrap; }
        table.rincian td.amount { width: 16%; text-align: right; white-space: nowrap; padding-right: 12pt; }
        table.rincian td.sisa { width: 28%; }
        table.rincian tr.total td { padding-top: 4pt; }
        table.rincian tr.spacer td { height: 7pt; padding: 0; }
        table.ttd-date { width: 100%; margin-top: 24pt; }
        table.ttd-date td { vertical-align: bottom; padding: 0; }
        table.ttd-date td.half { width: 50%; }
        table.ttd { width: 100%; margin-top: 5pt; page-break-inside: avoid; }
        table.ttd td { vertical-align: top; line-height: 1.3; }
        table.ttd td.left { width: 50%; }
        table.ttd td.right { width: 50%; }
        .ttd-space { height: 52pt; }
    </style>
</head>
<body>
    @php
        $tanggal = $p->tanggal_pemeriksaan;
        $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][$tanggal->dayOfWeek] ?? $tanggal->translatedFormat('l');
        $bulanNama = config('k7b.nama_bulan')[$tanggal->month] ?? $tanggal->format('F');
        $tanggalHuruf = ucfirst(\App\Support\Format::terbilang($tanggal->day)) . ' ' . $bulanNama . ' ' . ucfirst(\App\Support\Format::terbilang($tanggal->year));
        $tanggalTeks = \App\Support\Format::tanggalIndo($tanggal->format('Y-m-d'));

        $fisik = (float) $p->jumlah_uang_fisik;
        $saldoBank = (float) $p->saldo_bank_buku;
        $saldoTunai = (float) $p->saldo_tunai_buku;
        $jumlah = $fisik + $saldoBank;
        $saldoBuku = $saldoTunai + $saldoBank;
        $perbedaan = $jumlah - $saldoBuku;

        $namaKepala = $p->nama_kepala_sekolah ?: ($ttd['kepala_nama'] ?? '');
        $nipKepala = $p->nip_kepala_sekolah ?: ($ttd['kepala_nip'] ?? '');
        $namaBendahara = $p->nama_bendahara ?: ($ttd['bendahara_nama'] ?? '');
        $nipBendahara = $p->nip_bendahara ?: ($ttd['bendahara_nip'] ?? '');
        $namaSekolah = $sekolah['nama'] ?? ($p->sekolah_nama ?: 'Sekolah');

        $skKepalaNomor = trim((string) ($p->sk_kepala_nomor ?: ($sk['sk_kepala_nomor'] ?? '')));
        $skKepalaTanggal = $p->sk_kepala_tanggal
            ? \App\Support\Format::tanggalIndo($p->sk_kepala_tanggal->format('Y-m-d'))
            : (! empty($sk['sk_kepala_tanggal']) ? \App\Support\Format::tanggalIndo((string) $sk['sk_kepala_tanggal']) : '');
        $skBendaharaNomor = trim((string) ($p->sk_bendahara_nomor ?: ($sk['sk_bendahara_nomor'] ?? '')));
        $skBendaharaTanggal = $p->sk_bendahara_tanggal
            ? \App\Support\Format::tanggalIndo($p->sk_bendahara_tanggal->format('Y-m-d'))
            : (! empty($sk['sk_bendahara_tanggal']) ? \App\Support\Format::tanggalIndo((string) $sk['sk_bendahara_tanggal']) : '');
    @endphp

    <div class="form-code">FORMULIR BOS-K7c</div>
    <div class="title">BERITA ACARA PEMERIKSAAN KAS</div>

    <p>
        Pada hari ini {{ $hari }} Tanggal {{ $tanggalHuruf }} bertanda tangan di bawah ini, Kami Kepala Sekolah
        @if ($skKepalaNomor !== '')
            yang ditunjuk berdasarkan Surat Keputusan No : {{ $skKepalaNomor }}@if ($skKepalaTanggal !== '') tanggal {{ $skKepalaTanggal }}@endif
        @else
            {{ $namaSekolah }} yang ditunjuk
        @endif
        untuk melakukan pemeriksaan kas:
    </p>

    <table class="identitas identitas-first">
        <tr>
            <td class="lbl">Nama</td>
            <td class="colon">:</td>
            <td>{{ $namaKepala ?: '-' }}</td>
        </tr>
        <tr>
            <td class="lbl">Jabatan</td>
            <td class="colon">:</td>
            <td>Kepala Sekolah</td>
        </tr>
    </table>

    <p>Melakukan Pemeriksaan Kas Kepada :</p>

    <table class="identitas">
        <tr>
            <td class="lbl">Nama</td>
            <td class="colon">:</td>
            <td>{{ $namaBendahara ?: '-' }}</td>
        </tr>
        <tr>
            <td class="lbl">Jabatan</td>
            <td class="colon">:</td>
            <td>Bendahara BOS</td>
        </tr>
    </table>

    <p>
        @if ($skBendaharaNomor !== '')
            Yang berdasarkan Surat Keputusan No. {{ $skBendaharaNomor }}@if ($skBendaharaTanggal !== '') tanggal {{ $skBendaharaTanggal }}@endif
            ditugaskan bendahara BOS {{ $namaSekolah }}.
        @else
            Yang berdasarkan tugas yang diberikan kepada Bendahara BOS {{ $namaSekolah }}
            pada Tahun Anggaran {{ $p->tahun }}.
        @endif
    </p>

    <p class="mb-0">
        Berdasarkan pemeriksaan Kas serta Bukti-Bukti dalam Pengurusan itu, Kami Menemui
        Kenyataan Sebagai Berikut :
    </p>

    <table class="rincian">
        <tr>
            <td class="lbl">a) Uang Kertas Bank, Uang Logam</td>
            <td class="rp">Rp</td>
            <td class="amount">{{ \App\Support\Format::angkaAtauStrip($fisik) }}</td>
            <td class="sisa"></td>
        </tr>
        <tr>
            <td class="lbl">b) Saldo Bank</td>
            <td class="rp">Rp</td>
            <td class="amount">{{ \App\Support\Format::angkaAtauStrip($saldoBank) }}</td>
            <td class="sisa"></td>
        </tr>
        <tr>
            <td class="lbl">c) Surat Berharga</td>
            <td class="rp">Rp</td>
            <td class="amount">-</td>
            <td class="sisa"></td>
        </tr>
        <tr class="total">
            <td class="lbl" style="text-align: right; padding-right: 14pt;">Jumlah</td>
            <td class="rp">Rp</td>
            <td class="amount">{{ \App\Support\Format::angkaAtauStrip($jumlah) }}</td>
            <td class="sisa"></td>
        </tr>
        <tr class="spacer"><td colspan="4"></td></tr>
        <tr>
            <td class="lbl">Saldo Uang Menurut Buku Kas Umum</td>
            <td class="rp">Rp</td>
            <td class="amount">{{ \App\Support\Format::angkaAtauStrip($saldoBuku) }}</td>
            <td class="sisa"></td>
        </tr>
        <tr>
            <td class="lbl">Perbedaan antara Saldo Kas Dan Saldo Buku</td>
            <td class="rp">Rp</td>
            <td class="amount">{{ \App\Support\Format::angkaAtauStrip($perbedaan) }}</td>
            <td class="sisa"></td>
        </tr>
    </table>

    <table class="ttd-date">
        <tr>
            <td class="half"></td>
            <td class="half">Tanggal, {{ $tanggalTeks }}</td>
        </tr>
    </table>
    <table class="ttd">
        <tr>
            <td class="left">
                <div>Bendahara/ Pemegang Kas</div>
                <div class="ttd-space"></div>
                <div>{{ $namaBendahara }}</div>
                @if ($nipBendahara !== '')
                    <div>NIP. {{ $nipBendahara }}</div>
                @endif
            </td>
            <td class="right">
                <div>Kepala Sekolah</div>
                <div class="ttd-space"></div>
                <div>{{ $namaKepala }}</div>
                @if ($nipKepala !== '')
                    <div>NIP. {{ $nipKepala }}</div>
                @endif
            </td>
        </tr>
    </table>
</body>
</html>
