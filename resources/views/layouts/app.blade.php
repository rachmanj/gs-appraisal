<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'GS Appraisal')</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; margin: 0; color: #1f2937; background: #f6f7f9; }
        nav { background: #111827; color: #fff; padding: 12px 20px; display: flex; justify-content: space-between; align-items: center; }
        nav a { color: #fff; text-decoration: none; margin-left: 16px; }
        nav .brand { font-weight: 700; }
        main { max-width: 1100px; margin: 24px auto; padding: 0 20px; }
        h1 { margin-top: 0; }
        table { width: 100%; border-collapse: collapse; background: #fff; }
        th, td { border: 1px solid #e5e7eb; padding: 8px 10px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; }
        .category-row td { background: #eef2ff; font-weight: 700; }
        .muted { color: #6b7280; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: 12px; }
        .badge-archived { background: #fee2e2; color: #b91c1c; }
        .badge-open { background: #dcfce7; color: #166534; }
        .btn { display: inline-block; padding: 6px 12px; border: 1px solid #d1d5db; border-radius: 6px; text-decoration: none; color: #111827; background: #fff; cursor: pointer; font-size: 14px; }
        .btn-primary { background: #2563eb; border-color: #2563eb; color: #fff; }
        .btn-danger { background: #dc2626; border-color: #dc2626; color: #fff; }
        .alert { padding: 10px 14px; border-radius: 6px; margin-bottom: 16px; }
        .alert-success { background: #dcfce7; color: #166534; }
        .alert-error { background: #fee2e2; color: #b91c1c; }
        label { display: block; margin: 12px 0 4px; font-weight: 600; }
        input[type=text], input[type=password], input[type=number], textarea, select { width: 100%; padding: 8px; border: 1px solid #d1d5db; border-radius: 6px; }
        .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 16px; margin-bottom: 12px; }
    </style>
</head>
<body>
    @auth
    <nav>
        <a class="brand" href="{{ route('home') }}">GS Appraisal</a>
        <div>
            <a href="{{ route('history.index') }}">Riwayat</a>
            <span class="muted" style="color:#d1d5db;">{{ auth()->user()->username }} ({{ auth()->user()->role }})</span>
            <form action="{{ route('logout') }}" method="POST" style="display:inline;">
                @csrf
                <button type="submit" class="btn" style="margin-left:12px;">Logout</button>
            </form>
        </div>
    </nav>
    @endauth

    <main>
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
</body>
</html>
