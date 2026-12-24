@extends('layouts.app')

@section('title', 'Konfirmasi Pulihkan Snapshot — GS Appraisal')

@section('content')
    <h1>Konfirmasi Pulihkan Tahun {{ $snapshot->year }}</h1>

    <p class="muted">{{ $division->name }}</p>

    @php
        $rc = $snapshot->row_counts;
        $waktu = \App\Support\Waktu::wita($snapshot->created_at);
    @endphp

    <div class="card">
        <h2>Dampak operasi</h2>
        <p style="font-weight: bold;">
            Tahun {{ $snapshot->year }} akan DIKEMBALIKAN ke isi snapshot {{ $waktu }}:
            {{ $rc['kpis'] ?? 0 }} KPI, {{ $rc['kpi_categories'] ?? 0 }} kategori,
            {{ $rc['kpi_month_values'] ?? 0 }} nilai bulan, {{ $rc['evidence_files'] ?? 0 }} bukti,
            {{ $rc['change_logs'] ?? 0 }} riwayat perubahan;
            baris tahun {{ $snapshot->year }} yang sekarang dihapus lebih dulu.
        </p>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('divisions.snapshot.restore', [$division, $snapshot]) }}">
            @csrf

            <input type="hidden" name="confirm_token" value="{{ $confirm_token }}">

            <label for="confirm">Ketik teks konfirmasi</label>
            <input type="text" id="confirm" name="confirm" placeholder="PULIHKAN {{ $snapshot->year }}" required>

            <label for="password">Kata sandi Anda</label>
            <input type="password" id="password" name="password" required>

            <label>
                <input type="checkbox" name="ack" value="1">
                Saya paham baris tahun {{ $snapshot->year }} yang sekarang akan dihapus lalu diganti isi snapshot
            </label>

            <div style="margin-top: 16px;">
                <button type="submit" class="btn btn-danger">Pulihkan</button>
                <a class="btn" href="{{ route('divisions.index') }}">Batal</a>
            </div>
        </form>
    </div>
@endsection
