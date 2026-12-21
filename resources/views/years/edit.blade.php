@extends('layouts.app')

@section('title', 'Edit KPI — GS Appraisal')

@section('content')
    <h1>Edit KPI {{ $appraisalYear->year }}</h1>

    <div class="card">
        <form method="POST" action="{{ route('kpi.update', [$appraisalYear->year, $kpi->id]) }}">
            @csrf
            @method('PUT')

            <label for="plan_activity">Plan Activity</label>
            <textarea id="plan_activity" name="plan_activity" rows="3" required>{{ old('plan_activity', $kpi->plan_activity) }}</textarea>

            <label for="satuan">Satuan</label>
            <input type="text" id="satuan" name="satuan" value="{{ old('satuan', $kpi->satuan) }}">

            <label for="indikator">Indikator</label>
            <input type="text" id="indikator" name="indikator" value="{{ old('indikator', $kpi->indikator) }}">

            <label for="target">Target</label>
            <input type="text" id="target" name="target" value="{{ old('target', $kpi->target_month !== null ? \App\Support\IndonesianMonth::numberToName($kpi->target_month) : (string) $kpi->target_number) }}">

            <label for="sort">Urutan (sort)</label>
            <input type="number" id="sort" name="sort" min="0" value="{{ old('sort', $kpi->sort) }}">

            <div style="margin-top: 16px;">
                <button type="submit" class="btn btn-primary">Simpan</button>
                <a class="btn" href="{{ route('years.show', $appraisalYear->year) }}">Batal</a>
            </div>
        </form>
    </div>
@endsection
