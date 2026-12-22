{{-- Blok tanda tangan standar untuk PDF K7B/K7C --}}
@php
    $tempatTanggal = trim((string) ($ttd['tempat'] ?? ''));
    $tanggal = $tanggalCetak ?? now();
    $tanggalTeks = $tanggal->day . ' ' . (config('k7b.nama_bulan')[$tanggal->month] ?? $tanggal->format('F')) . ' ' . $tanggal->year;
    $denganKomite = $denganKomite ?? false;
@endphp
<table class="ttd">
    <tr>
        <td colspan="3" style="text-align: right; padding-bottom: 4px;">
            {{ $tempatTanggal !== '' ? $tempatTanggal . ', ' : '' }}{{ $tanggalTeks }}
        </td>
    </tr>
    <tr>
        <td style="width: 33%;">
            <div>Mengetahui,</div>
            <div>Komite Sekolah</div>
            <div class="space"></div>
            <div class="nama">{{ $ttd['komite_nama'] ?? '' }}</div>
            @if (! empty($ttd['komite_nip']))<div>NIP. {{ $ttd['komite_nip'] }}</div>@endif
        </td>
        <td style="width: 34%;">
            <div>&nbsp;</div>
            <div>Kepala Sekolah</div>
            <div class="space"></div>
            <div class="nama">{{ $ttd['kepala_nama'] ?? '' }}</div>
            @if (! empty($ttd['kepala_nip']))<div>NIP. {{ $ttd['kepala_nip'] }}</div>@endif
        </td>
        <td style="width: 33%;">
            <div>&nbsp;</div>
            <div>Bendahara</div>
            <div class="space"></div>
            <div class="nama">{{ $ttd['bendahara_nama'] ?? '' }}</div>
            @if (! empty($ttd['bendahara_nip']))<div>NIP. {{ $ttd['bendahara_nip'] }}</div>@endif
        </td>
    </tr>
</table>
