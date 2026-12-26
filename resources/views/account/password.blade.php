@extends('layouts.app')

@section('title', 'Ubah Kata Sandi — GS Appraisal')

@section('content')
    <h1>Ubah Kata Sandi</h1>

    @if ($errors->any())
        <div class="alert alert-error">
            <ul style="margin:0;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    <div class="card" style="max-width: 440px;">
        <form method="POST" action="{{ route('account.password.update') }}">
            @csrf
            @method('PUT')

            <label for="current_password">Kata Sandi Saat Ini</label>
            <input type="password" id="current_password" name="current_password" required autofocus>

            <label for="password">Kata Sandi Baru</label>
            <input type="password" id="password" name="password" required>

            <label for="password_confirmation">Konfirmasi Kata Sandi Baru</label>
            <input type="password" id="password_confirmation" name="password_confirmation" required>

            <button type="submit" class="btn btn-primary" style="margin-top: 16px;">Simpan Kata Sandi</button>
        </form>
    </div>

    <p style="margin-top: 16px;"><a href="{{ route('home') }}">&larr; Kembali ke Beranda</a></p>
@endsection
