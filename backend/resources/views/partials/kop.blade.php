<table class="kop">
    <tr>
        <td class="logo">
            @if (! empty($logo))
                <img src="{{ $logo }}" alt="Logo">
            @endif
        </td>
        <td class="center">
            <div style="font-size: 9px; text-transform: uppercase;">Pemerintah Daerah &middot; Dinas Pendidikan</div>
            <div class="sekolah">{{ $sekolah['nama'] ?? '' }}</div>
            <div class="alamat">
                @if (! empty($sekolah['alamat'])){{ $sekolah['alamat'] }} &middot; @endif NPSN {{ $sekolah['npsn'] ?? '-' }}
            </div>
        </td>
        <td class="logo"></td>
    </tr>
</table>
<div class="kop-line"></div>
