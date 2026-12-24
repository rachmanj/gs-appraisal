@extends('layouts.app')

@section('title', 'Ajukan Perubahan KPI — GS Appraisal')

@section('content')
    <h1>Ajukan Perubahan KPI {{ $appraisalYear->year }}</h1>

    <p class="muted">
        {{ $appraisalYear->division?->name }} · Tahun {{ $appraisalYear->year }}
    </p>

    <div class="card">
        <h2>Ringkasan KPI</h2>
        <p>
            <strong>Plan Activity:</strong> {{ $kpi->plan_activity }}<br>
            <strong>Satuan:</strong> {{ $kpi->satuan ?: '-' }} ·
            <strong>Indikator:</strong> {{ $kpi->indikator ?: '-' }} ·
            <strong>Target:</strong>
            @if ($kpi->target_month !== null)
                {{ \App\Support\IndonesianMonth::numberToName($kpi->target_month) }}
            @elseif ($kpi->target_number !== null)
                {{ \App\Support\NumberFormat::trim((string) $kpi->target_number) }}
            @else
                -
            @endif
        </p>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('approval.request.store', [$appraisalYear->year, $kpi->id]) }}">
            @csrf

            <label for="plan_activity">Plan Activity</label>
            <textarea id="plan_activity" name="plan_activity" rows="3">{{ old('plan_activity', $kpi->plan_activity) }}</textarea>

            <label for="satuan">Satuan</label>
            <input type="text" id="satuan" name="satuan" maxlength="50" value="{{ old('satuan', $kpi->satuan) }}">

            <label for="indikator">Indikator</label>
            <input type="text" id="indikator" name="indikator" maxlength="50" value="{{ old('indikator', $kpi->indikator) }}">

            <label for="target">Target</label>
            <input type="text" id="target" name="target" value="{{ old('target', $kpi->target_month !== null ? \App\Support\IndonesianMonth::numberToName($kpi->target_month) : \App\Support\NumberFormat::trim((string) $kpi->target_number)) }}">

            <label for="sort">Urutan (sort)</label>
            <input type="number" id="sort" name="sort" min="0" value="{{ old('sort', $kpi->sort) }}">

            <label for="reason">Alasan perubahan</label>
            <textarea id="reason" name="reason" rows="3" required minlength="3" maxlength="2000">{{ old('reason') }}</textarea>

            <div style="margin-top: 16px;">
                <button type="submit" class="btn btn-primary">Ajukan</button>
                <a class="btn" href="{{ route('years.show', \App\Support\DivisionScope::yearUrlParams(request(), $appraisalYear)) }}">Batal</a>
            </div>
        </form>
    </div>
@endsection
