@extends('layouts.app')

@section('title', 'Beranda — GS Appraisal')

@section('content')
    <h1>Daftar Tahun</h1>

    @if ($noDivision)
        <p class="muted">Akun belum dihubungkan ke divisi.</p>
    @else
        @forelse ($years as $year)
            <div class="card">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <strong>{{ $year->year }}</strong>
                        <span class="muted">{{ $year->division?->name }}</span>
                        <span class="badge {{ $year->isArchived() ? 'badge-archived' : 'badge-open' }}">
                            {{ $year->isArchived() ? 'Arsip' : 'Berjalan' }}
                        </span>
                    </div>
                    <div>
                        <span class="muted">{{ $year->kpis_count }} KPI</span>
                        <a class="btn btn-primary" href="{{ route('matrix.index', \App\Support\DivisionScope::yearUrlParams(request(), $year)) }}">Matriks</a>
                        <a class="btn" href="{{ route('summary.show', \App\Support\DivisionScope::yearUrlParams(request(), $year)) }}">Ringkasan</a>
                        @if (auth()->user()->isAdmin())
                            <a class="btn" href="{{ route('years.show', \App\Support\DivisionScope::yearUrlParams(request(), $year)) }}">Master KPI</a>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <p class="muted">Belum ada tahun. Jalankan <code>php artisan gs:import-2025</code> untuk mengimpor 2025.</p>
        @endforelse
    @endif
@endsection
