<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>K7B — Register Penutupan Kas</title>
    <style>
        @page { margin: 1.3cm 1.9cm 1.15cm 1.9cm; }
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.3pt; color: #000; margin: 0; line-height: 1.22; }
        table { border-collapse: collapse; }
        .form-code { text-align: right; font-weight: bold; font-size: 8.3pt; text-transform: uppercase; letter-spacing: .2pt; }
        .title { text-align: center; font-weight: bold; font-size: 10.5pt; text-transform: uppercase; margin: 0 0 12pt; letter-spacing: .2pt; }
        table.meta { width: 100%; margin-bottom: 7pt; table-layout: fixed; }
        table.meta td { padding: 2.1pt 0; vertical-align: top; }
        table.meta td.lbl { width: 37%; white-space: nowrap; }
        table.meta td.lbl.right { text-align: right; padding-right: 5pt; }
        table.meta td.colon { width: 2%; }
        table.meta td.rp { width: 4%; white-space: nowrap; }
        table.meta td.amount { width: 12.5%; text-align: right; white-space: nowrap; padding-right: 9pt; }
        table.meta td.val { width: 44.5%; }
        .section-head { margin: 0 0 4pt; }
        table.uang { width: 78%; margin-left: 2.6%; margin-bottom: 4pt; table-layout: fixed; }
        table.uang td { padding: 1.55pt 0; vertical-align: top; }
        table.uang td.no { width: 6%; }
        table.uang td.uraian { width: 32%; }
        table.uang td.rp { width: 6%; white-space: nowrap; }
        table.uang td.pecahan { width: 13%; text-align: right; white-space: nowrap; }
        table.uang td.jumlah { width: 9%; text-align: right; white-space: nowrap; }
        table.uang td.satuan { width: 13%; padding-left: 5pt; white-space: nowrap; }
        table.uang td.total { width: 14%; text-align: right; white-space: nowrap; }
        table.uang td.sublabel { text-align: right; padding-right: 5pt; white-space: nowrap; }
        table.uang tr.gap td { height: 4pt; padding: 0; }
        .penjelasan { margin: 5pt 0 0; }
        table.ttd { width: 100%; margin-top: 12pt; page-break-inside: avoid; }
        table.ttd td { vertical-align: top; font-size: 8.3pt; line-height: 1.25; }
        table.ttd td.left { width: 48%; }
        table.ttd td.gap { width: 4%; }
        table.ttd td.right { width: 48%; }
        .ttd-space { height: 36pt; }
        .ttd-spacer { visibility: hidden; }
        .ttd-name { white-space: nowrap; }
    </style>
</head>
<body>
    <div class="form-code">FORMULIR BOS-K7b</div>
    <div class="title">REGISTER PENUTUPAN KAS</div>

    <table class="meta">
        <tr>
            <td class="lbl">Tanggal Penutupan Kas</td>
            <td class="colon">:</td>
            <td class="val" colspan="3">{{ $formulir['tanggal_penutupan_teks'] }}</td>
        </tr>
        <tr>
            <td class="lbl">Nama Penutupan kas (pemegang Kas)</td>
            <td class="colon">:</td>
            <td class="val" colspan="3">{{ $formulir['nama_pemegang_kas'] ?: '-' }}</td>
        </tr>
        <tr>
            <td class="lbl">Tanggal Penutupan Kas Yang Lalu</td>
            <td class="colon">:</td>
            <td class="val" colspan="3">{{ $formulir['tanggal_lalu_teks'] }}</td>
        </tr>
        <tr>
            <td class="lbl">Jumlah Total Penerimaan</td>
            <td class="colon">:</td>
            <td class="rp">Rp</td>
            <td class="amount">{{ \App\Support\Format::angkaAtauStrip($formulir['penerimaan']) }}</td>
            <td class="val"></td>
        </tr>
        <tr>
            <td class="lbl">Jumlah Total Pengeluaran</td>
            <td class="colon">:</td>
            <td class="rp">Rp</td>
            <td class="amount">{{ \App\Support\Format::angkaAtauStrip($formulir['pengeluaran']) }}</td>
            <td class="val"></td>
        </tr>
        <tr>
            <td class="lbl right">Saldo Buku (A = D - K)</td>
            <td class="colon">:</td>
            <td class="rp">Rp</td>
            <td class="amount">{{ \App\Support\Format::angkaAtauStrip($formulir['saldo_buku']) }}</td>
            <td class="val"></td>
        </tr>
        <tr>
            <td class="lbl right">Saldo Kas (B)</td>
            <td class="colon">:</td>
            <td class="rp">Rp</td>
            <td class="amount">{{ \App\Support\Format::angkaAtauStrip($formulir['saldo_kas']) }}</td>
            <td class="val"></td>
        </tr>
    </table>

    <div class="section-head">Saldo Kas B terdiri Dari :</div>

    <table class="uang">
        @foreach ($formulir['kertas'] as $i => $item)
            <tr>
                <td class="no">{{ $i === 0 ? '1' : '' }}</td>
                <td class="uraian">Lembaran Uang Kertas</td>
                <td class="rp">Rp</td>
                <td class="pecahan">{{ \App\Support\Format::angka($item['nilai']) }}</td>
                <td class="jumlah">{{ $item['jumlah'] }}</td>
                <td class="satuan">Lembar</td>
                <td class="rp">Rp</td>
                <td class="total">{{ \App\Support\Format::angkaAtauStrip($item['subtotal']) }}</td>
            </tr>
        @endforeach
        <tr>
            <td class="sublabel" colspan="6">Sub Jumlah (1)</td>
            <td class="rp">Rp</td>
            <td class="total">{{ \App\Support\Format::angkaAtauStrip($formulir['sub_kertas']) }}</td>
        </tr>
        @foreach ($formulir['logam'] as $i => $item)
            <tr>
                <td class="no">{{ $i === 0 ? '2' : '' }}</td>
                <td class="uraian">Keping Uang Logam</td>
                <td class="rp">Rp</td>
                <td class="pecahan">{{ \App\Support\Format::angka($item['nilai']) }}</td>
                <td class="jumlah">{{ $item['jumlah'] }}</td>
                <td class="satuan">Keping</td>
                <td class="rp">Rp</td>
                <td class="total">{{ \App\Support\Format::angkaAtauStrip($item['subtotal']) }}</td>
            </tr>
        @endforeach
        <tr>
            <td class="sublabel" colspan="6">Sub Jumlah (2)</td>
            <td class="rp">Rp</td>
            <td class="total">{{ \App\Support\Format::angkaAtauStrip($formulir['sub_logam']) }}</td>
        </tr>
        <tr class="gap"><td colspan="8"></td></tr>
        <tr>
            <td class="no">3</td>
            <td>Saldo Bank, Surat Berharga</td>
            <td class="sublabel" colspan="4">Sub Jumlah (3)</td>
            <td class="rp">Rp</td>
            <td class="total">{{ \App\Support\Format::angkaAtauStrip($formulir['sub_bank']) }}</td>
        </tr>
        <tr class="gap"><td colspan="8"></td></tr>
        <tr>
            <td class="sublabel" colspan="6">Jumlah(1+2+3)</td>
            <td class="rp">Rp</td>
            <td class="total">{{ \App\Support\Format::angkaAtauStrip($formulir['jumlah']) }}</td>
        </tr>
        <tr>
            <td colspan="6">Perbedaan (A-B)</td>
            <td class="rp">Rp</td>
            <td class="total">{{ \App\Support\Format::angkaAtauStrip($formulir['perbedaan']) }}</td>
        </tr>
    </table>

    <div class="penjelasan">Penjelasan Perbedaan : {{ $formulir['penjelasan'] }}</div>

    <table class="ttd">
        <tr>
            <td class="left">
                <div class="ttd-spacer">&nbsp;</div>
                <div>Yang Diperiksa</div>
                <div>Bendahara /Pemegang Kas</div>
                <div class="ttd-space"></div>
                <div class="ttd-name">{{ $formulir['nama_pemegang_kas'] }}</div>
                @if ($formulir['nip_bendahara'] !== '')
                    <div>NIP. {{ $formulir['nip_bendahara'] }}</div>
                @endif
            </td>
            <td class="gap"></td>
            <td class="right">
                <div>Tanggal , {{ $formulir['tanggal_penutupan_teks'] }}</div>
                <div>Yang Memeriksa</div>
                <div>Kepala Sekolah</div>
                <div class="ttd-space"></div>
                <div class="ttd-name">{{ $formulir['nama_kepala'] }}</div>
                @if ($formulir['nip_kepala'] !== '')
                    <div>NIP. {{ $formulir['nip_kepala'] }}</div>
                @endif
            </td>
        </tr>
    </table>
</body>
</html>
