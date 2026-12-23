@extends('layouts.app')

@section('title', 'Bukti KPI Bulan '.$month.' — GS Appraisal')

@section('content')
    <h1>Bukti — {{ \App\Support\IndonesianMonth::numberToName($month) }} {{ $year->year }}</h1>

    @include('matrix._evidence_body', ['modal' => false])

    <p style="margin-top: 16px;">
        <a class="btn" href="{{ route('matrix.index', $year->year) }}">Kembali ke Matriks</a>
    </p>
@endsection
