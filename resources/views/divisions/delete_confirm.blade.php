@extends('layouts.app')

@section('title', 'Konfirmasi Hapus Divisi — GS Appraisal')

@section('content')
    <h1>Konfirmasi Hapus Divisi {{ $division->code }}</h1>

    <p class="muted">{{ $division->name }}</p>

    @if ($hasYears)
        <div class="alert alert-error">
            Divisi masih punya tahun appraisal; <strong>tidak bisa dihapus</strong>. Hapus semua tahunnya terlebih dahulu.
        </div>
    @endif

    <div class="card">
        <h2>Dampak operasi</h2>
        <p>Menghapus semua data tahun tujuan secara permanen. Tindakan ini tercatat dan tidak bisa dibatalkan tanpa snapshot.</p>
        <ul>
            <li>Tahun: {{ $counts['tahun'] }}</li>
            <li>KPI: {{ $counts['kpis'] }}</li>
            <li>Nilai bulan: {{ $counts['nilai'] }}</li>
            <li>Bukti: {{ $counts['bukti'] }}</li>
        </ul>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('divisions.destroy', $division) }}">
            @csrf
            @method('DELETE')

            <input type="hidden" name="confirm_token" value="{{ $confirm_token }}">

            <label for="confirm">Ketik teks konfirmasi</label>
            <input type="text" id="confirm" name="confirm" placeholder="HAPUS {{ $division->code }}" required>

            <label for="password">Kata sandi Anda</label>
            <input type="password" id="password" name="password" required>

            <label>
                <input type="checkbox" name="ack" value="1">
                Saya paham divisi {{ $division->code }} dan seluruh datanya dihapus permanen
            </label>

            <div style="margin-top: 16px;">
                <button type="submit" class="btn btn-danger">Hapus divisi</button>
                <a class="btn" href="{{ route('divisions.index') }}">Batal</a>
            </div>
        </form>
    </div>
@endsection
