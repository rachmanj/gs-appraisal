@extends('layouts.app')

@section('title', 'Login — GS Appraisal')

@section('content')
    <div style="max-width: 380px; margin: 60px auto;">
        <div class="card">
            <h1>Login</h1>
            <form method="POST" action="{{ route('login') }}">
                @csrf
                <label for="username">Username</label>
                <input type="text" id="username" name="username" value="{{ old('username') }}" required autofocus>

                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>

                <button type="submit" class="btn btn-primary" style="margin-top: 16px; width: 100%;">Masuk</button>
            </form>
        </div>
    </div>
@endsection
