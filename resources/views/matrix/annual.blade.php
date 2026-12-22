@extends('layouts.app')

@section('title', 'Nilai Tahunan — GS Appraisal')

@section('content')
    <h1>Nilai Tahunan — {{ $kpi->plan_activity }}</h1>

    <p class="muted">
        {{ $kpi->category?->name }} ·
        {{ $kpi->plan_activity }} ·
        Satuan {{ $kpi->satuan ?: '-' }}
        @if ($kpi->target_month !== null)
            · Target {{ \App\Support\IndonesianMonth::numberToName($kpi->target_month) }}
        @elseif ($kpi->target_number !== null)
            · Target {{ \App\Support\NumberFormat::trim((string) $kpi->target_number) }}
        @endif
    </p>

    @include('matrix._annual_body', ['modal' => false])

    <p style="margin-top: 16px;">
        <a class="btn" href="{{ route('matrix.index', $year->year) }}">Kembali ke Matriks</a>
    </p>
@endsection
