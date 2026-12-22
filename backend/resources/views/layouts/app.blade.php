<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'KasBOS') — Laporan BOS K7B & K7C</title>
    <link rel="icon" type="image/png" href="{{ asset('img/kasbos-mark.png') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) ?: '1' }}">
</head>
<body class="@yield('body-class')">
@auth
<div class="app-shell">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-mark"><img src="{{ asset('img/kasbos-mark.png') }}" alt="KasBOS"></div>
            <div>
                <div class="brand-title">KasBOS</div>
                <div class="brand-sub">K7B &amp; K7C</div>
            </div>
        </div>

        <nav class="nav">
            <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <span class="nav-ico">&#9635;</span> Dashboard
            </a>
            <div class="nav-group">Laporan</div>
            <a href="{{ route('k7b.index') }}" class="nav-link {{ request()->routeIs('k7b.*') ? 'active' : '' }}">
                <span class="nav-ico">&#9776;</span> K7B — Register Penutupan Kas
            </a>
            <a href="{{ route('k7c.index') }}" class="nav-link {{ request()->routeIs('k7c.index') ? 'active' : '' }}">
                <span class="nav-ico">&#9998;</span> K7C — Berita Acara Pemeriksaan Kas
            </a>
            <a href="{{ route('k7c.riwayat') }}" class="nav-link {{ request()->routeIs('k7c.riwayat') ? 'active' : '' }}">
                <span class="nav-ico">&#8634;</span> Riwayat K7C
            </a>
            <div class="nav-group">Sistem</div>
            <a href="{{ route('pengaturan.index') }}" class="nav-link {{ request()->routeIs('pengaturan.*') ? 'active' : '' }}">
                <span class="nav-ico">&#9881;</span> Pengaturan
            </a>
        </nav>

        <div class="sidebar-foot">
            <div class="user-name">{{ auth()->user()->name ?? '' }}</div>
            <div class="user-mail">{{ auth()->user()->email ?? '' }}</div>
        </div>
    </aside>

    <main class="main">
        <header class="topbar">
            <div>
                <div class="topbar-title">@yield('title', 'Dashboard')</div>
                <div class="topbar-sub">@yield('subtitle', 'Laporan BOS — K7B & K7C')</div>
            </div>
            <div class="topbar-right">
                @hasSection('actions')
                    <div class="topbar-actions">@yield('actions')</div>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm" title="Keluar dari aplikasi">Keluar</button>
                </form>
            </div>
        </header>

        <div class="content">
            @if (session('status'))
                <div class="alert alert-success">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger">
                    <strong>Terjadi kesalahan:</strong>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </div>
    </main>
</div>
@else
    @yield('content')
@endauth
<script src="{{ asset('js/app.js') }}?v={{ @filemtime(public_path('js/app.js')) ?: '1' }}"></script>
@stack('scripts')
</body>
</html>
