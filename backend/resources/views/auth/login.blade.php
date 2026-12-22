@extends('layouts.app')

@section('title', 'Masuk')
@section('body-class', 'guest')

@section('content')
<div class="login-wrap">
    <div class="login-card">
        <div class="login-brand">
            <div class="brand-mark" style="width:44px;height:44px;"><img src="{{ asset('img/kasbos-mark.png') }}" alt="KasBOS"></div>
            <div>
                <h1 class="login-title">KasBOS</h1>
                <div class="text-muted" style="font-size:12px;">Laporan BOS — K7B &amp; K7C</div>
            </div>
        </div>

        <p class="login-sub">Silakan masuk dengan akun ARKAS Anda untuk melanjutkan.</p>

        @if ($connectionError)
            <div class="alert alert-danger">
                <strong>ARKAS belum dapat dihubungi.</strong><br>
                {{ $connectionError }}
            </div>
        @elseif ($sekolah)
            <div class="school-box">
                <strong>{{ $sekolah['nama'] }}</strong>
                NPSN {{ $sekolah['npsn'] }} @if($sekolah['alamat']) &middot; {{ $sekolah['alamat'] }} @endif
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('login.attempt') }}">
            @csrf
            <div style="margin-bottom:12px;">
                <label class="field-label" for="email">Email ARKAS</label>
                <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="nama@sekolah.sch.id">
            </div>
            <div style="margin-bottom:16px;">
                <label class="field-label" for="password">Password ARKAS</label>
                <input type="password" id="password" name="password" class="form-control" required autocomplete="current-password" placeholder="••••••••">
            </div>
            <button type="submit" class="btn btn-lg btn-block" @if($connectionError) disabled @endif>Masuk</button>
        </form>

        <p class="form-hint" style="margin-top:16px;text-align:center;">
            Pastikan aplikasi ARKAS sudah terpasang di komputer ini.
        </p>
    </div>
</div>
@endsection
