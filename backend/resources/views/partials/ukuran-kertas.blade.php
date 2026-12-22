@php
    $selectId = $selectId ?? 'pilihan-ukuran-kertas';
    $selectedKey = $selectedKey ?? \App\Support\UkuranKertas::defaultKey();
@endphp
<select name="ukuran" id="{{ $selectId }}" class="form-control js-ukuran-kertas">
    @foreach (\App\Support\UkuranKertas::daftar() as $key => $item)
        <option value="{{ $key }}" @selected($key === $selectedKey)>{{ $item['label'] }} ({{ $item['keterangan'] }})</option>
    @endforeach
</select>
