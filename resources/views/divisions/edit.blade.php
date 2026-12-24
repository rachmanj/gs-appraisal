@extends('layouts.app')

@section('title', 'Edit Divisi — GS Appraisal')

@section('content')
    <h1>Edit Divisi</h1>

    <div class="card">
        <form method="POST" action="{{ route('divisions.update', $division) }}">
            @csrf
            @method('PUT')

            <div>
                <label for="code">Code</label>
                <input type="text" id="code" name="code" value="{{ old('code', $division->code) }}" required>
            </div>

            <div>
                <label for="name">Nama</label>
                <input type="text" id="name" name="name" value="{{ old('name', $division->name) }}" required>
            </div>

            <div>
                <label for="hero_departments">Department HERO (pisahkan dengan koma)</label>
                <input type="text" id="hero_departments" name="hero_departments" value="{{ old('hero_departments', implode(', ', $division->heroDepartmentNames())) }}">
            </div>

            <div style="margin-top: 12px;">
                <button type="submit" class="btn btn-primary">Simpan</button>
                <a class="btn" href="{{ route('divisions.index') }}">Batal</a>
            </div>
        </form>
    </div>
@endsection
