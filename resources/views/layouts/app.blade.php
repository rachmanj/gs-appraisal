<!DOCTYPE html>
<html lang="id" data-theme="light" @if(request()->routeIs('login')) data-force-theme="dark" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'GS Appraisal')</title>
    <script>
        (function () {
            try {
                var forced = document.documentElement.getAttribute('data-force-theme');
                var stored = localStorage.getItem('gs-theme');
                var theme = forced || stored || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.documentElement.setAttribute('data-theme', theme);
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        })();
    </script>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) ?: '1' }}">
</head>
<body class="@if(request()->routeIs('login')) login-page @endif">
    @auth
        @php
            $user = auth()->user();
            $isAdmin = $user->isAdmin();
            $navYear = isset($appraisalYear)
                ? $appraisalYear->year
                : optional(\App\Support\DivisionScope::visibleYears($user)->where('status', 'open')->orderByDesc('year')->first())->year;
            $canApprove = $user->isDirector() || $isAdmin;
            $pendingCount = 0;
            if ($canApprove) {
                $pendingQuery = \App\Models\MasterChangeRequest::where('status', 'pending');
                if (! $isAdmin) {
                    $pendingQuery->where('division_id', $user->division_id);
                }
                $pendingCount = $pendingQuery->count();
            }
            $canMaster = $user->isSubmitter() || $isAdmin;
        @endphp

        <header class="topbar" id="topbar">
            <a class="brand" href="{{ route('home') }}">GS Appraisal</a>

            <nav class="topbar-nav" aria-label="Navigasi utama">
                <a href="{{ route('home') }}" @if(request()->routeIs('home')) aria-current="page" @endif>Beranda</a>
                @if($navYear)
                    <a href="{{ route('matrix.index', $navYear) }}" @if(request()->routeIs('matrix.index')) aria-current="page" @endif>Matriks</a>
                    <a href="{{ route('summary.show', $navYear) }}" @if(request()->routeIs('summary.show')) aria-current="page" @endif>Ringkasan</a>
                @endif
                <a href="{{ route('history.index') }}" @if(request()->routeIs('history.index')) aria-current="page" @endif>Riwayat</a>
                @if(auth()->user()->isManager() || $isAdmin)
                    <a href="{{ route('team.index') }}" @if(request()->routeIs('team.index')) aria-current="page" @endif>Tim</a>
                @endif
                @if($isAdmin)
                    <a href="{{ route('divisions.index') }}" @if(request()->routeIs('divisions.*')) aria-current="page" @endif>Divisi</a>
                @endif
                @if($canMaster && $navYear)
                    <a href="{{ route('years.show', $navYear) }}" @if(request()->routeIs('years.show')) aria-current="page" @endif>Master</a>
                @endif
                @if($canApprove)
                    <a href="{{ route('approval.index') }}" @if(request()->routeIs('approval.index')) aria-current="page" @endif>
                        Persetujuan
                        @if($pendingCount > 0)
                            <span class="badge badge-open">{{ $pendingCount }}</span>
                        @endif
                    </a>
                @endif
            </nav>

            <div class="topbar-right">
                <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Ganti ke mode gelap" aria-pressed="false">🌙</button>
                <details class="user-menu">
                    <summary class="topbar-user">{{ auth()->user()->username }} ({{ auth()->user()->role }})</summary>
                    <div class="user-menu-panel">
                        <a href="{{ route('account.password.edit') }}">Ubah Kata Sandi</a>
                        <form action="{{ route('logout') }}" method="POST" style="margin:0;">
                            @csrf
                            <button type="submit">Logout</button>
                        </form>
                    </div>
                </details>
                <button type="button" class="menu-toggle" id="menu-toggle" aria-label="Buka menu" aria-expanded="false" aria-controls="mobile-menu">☰</button>
            </div>
        </header>

        <nav class="mobile-menu" id="mobile-menu" aria-label="Menu">
            <a href="{{ route('home') }}" @if(request()->routeIs('home')) aria-current="page" @endif>Beranda</a>
            @if($navYear)
                <a href="{{ route('matrix.index', $navYear) }}" @if(request()->routeIs('matrix.index')) aria-current="page" @endif>Matriks</a>
                <a href="{{ route('summary.show', $navYear) }}" @if(request()->routeIs('summary.show')) aria-current="page" @endif>Ringkasan</a>
            @endif
            <a href="{{ route('history.index') }}" @if(request()->routeIs('history.index')) aria-current="page" @endif>Riwayat</a>
            @if(auth()->user()->isManager() || $isAdmin)
                <a href="{{ route('team.index') }}" @if(request()->routeIs('team.index')) aria-current="page" @endif>Tim</a>
            @endif
            @if($isAdmin)
                <a href="{{ route('divisions.index') }}" @if(request()->routeIs('divisions.*')) aria-current="page" @endif>Divisi</a>
            @endif
            @if($canMaster && $navYear)
                <a href="{{ route('years.show', $navYear) }}" @if(request()->routeIs('years.show')) aria-current="page" @endif>Master</a>
            @endif
            @if($canApprove)
                <a href="{{ route('approval.index') }}" @if(request()->routeIs('approval.index')) aria-current="page" @endif>
                    Persetujuan
                    @if($pendingCount > 0)
                        <span class="badge badge-open">{{ $pendingCount }}</span>
                    @endif
                </a>
            @endif
            <a href="{{ route('account.password.edit') }}" @if(request()->routeIs('account.password.edit')) aria-current="page" @endif>Ubah Kata Sandi</a>
            <form action="{{ route('logout') }}" method="POST" style="margin:0;">
                @csrf
                <button type="submit" class="mobile-menu-logout">Logout</button>
            </form>
        </nav>
    @endauth

    <main class="@yield('main_class')">
        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-error">
                <ul style="margin:0;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    <dialog class="modal" id="cell-modal" aria-modal="true" aria-labelledby="cell-modal-title">
        <div class="modal-header">
            <h2 class="modal-title" id="cell-modal-title">Isian KPI</h2>
            <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
        </div>
        <div class="modal-errors" id="cell-modal-errors"></div>
        <div class="modal-body" id="cell-modal-body"></div>
    </dialog>

    <script src="{{ asset('js/app.js') }}?v={{ @filemtime(public_path('js/app.js')) ?: '1' }}"></script>
</body>
</html>
