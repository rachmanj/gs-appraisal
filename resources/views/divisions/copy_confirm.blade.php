@extends('layouts.app')

@section('title', 'Konfirmasi Salin Master — GS Appraisal')

@section('content')
    <h1>Konfirmasi Salin Master Tahun {{ $year }}</h1>

    <p class="muted">{{ $division->name }} · Salin master {{ $from }} → {{ $year }}</p>

    <div class="card">
        <h2>Dampak operasi</h2>
        <p style="font-weight: bold;">{{ $summary }}</p>
        <ul>
            <li>KPI: {{ $counts['kpis'] }}</li>
            <li>Kategori: {{ $counts['kategori'] }}</li>
            <li>Nilai bulan: {{ $counts['nilai'] }}</li>
            <li>Bukti: {{ $counts['bukti'] }}</li>
            <li>Riwayat perubahan: {{ $counts['riwayat'] }}</li>
        </ul>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('divisions.year.copy', [$division, $year]) }}">
            @csrf

            <input type="hidden" name="from" value="{{ $from }}">
            <input type="hidden" name="confirm_token" value="{{ $confirm_token }}">

            <label for="confirm">Ketik teks konfirmasi</label>
            <input type="text" id="confirm" name="confirm" placeholder="SALIN {{ $year }}" required>

            <label for="password">Kata sandi Anda</label>
            <input type="password" id="password" name="password" required>

            <label>
                <input type="checkbox" name="ack" value="1">
                Saya paham data tahun {{ $year }} dihapus permanen
            </label>

            <label for="reason">Alasan</label>
            <textarea id="reason" name="reason" rows="3" required minlength="3" maxlength="2000">{{ old('reason') }}</textarea>

            <div style="margin-top: 16px;">
                <button type="submit" class="btn btn-danger">Hapus &amp; salin</button>
                <a class="btn" href="{{ route('divisions.index') }}">Batal</a>
            </div>
        </form>
    </div>
@endsection
