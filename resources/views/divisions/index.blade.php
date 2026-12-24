@extends('layouts.app')

@section('title', 'Divisi — GS Appraisal')

@section('content')
    <h1>Divisi</h1>

    <div class="card">
        <h2>Tambah Divisi</h2>
        <form method="POST" action="{{ route('divisions.store') }}">
            @csrf
            <div style="display: flex; gap: 12px; align-items: end; flex-wrap: wrap;">
                <div>
                    <label for="code">Code</label>
                    <input type="text" id="code" name="code" value="{{ old('code') }}" required>
                </div>
                <div>
                    <label for="name">Nama</label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" required>
                </div>
                <div>
                    <label for="hero_departments">Department HERO (pisahkan dengan koma)</label>
                    <input type="text" id="hero_departments" name="hero_departments" value="{{ old('hero_departments') }}">
                </div>
                <button type="submit" class="btn btn-primary">Tambah</button>
            </div>
        </form>
    </div>

    <div style="overflow-x: auto;">
        <table>
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Nama</th>
                    <th>Department HERO</th>
                    <th>Tahun</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($divisions as $division)
                    <tr>
                        <td>{{ $division->code }}</td>
                        <td>{{ $division->name }}</td>
                        <td>
                            @php $departmentNames = $division->heroDepartmentNames(); @endphp
                            {{ $departmentNames === [] ? '-' : implode(', ', $departmentNames) }}
                        </td>
                        <td>
                            @forelse ($division->appraisalYears as $year)
                                <div style="margin-bottom: 6px;">
                                    <span class="badge {{ $year->isArchived() ? 'badge-archived' : 'badge-open' }}">
                                        {{ $year->isArchived() ? 'Arsip' : 'Berjalan' }}
                                    </span>
                                    {{ $year->year }} · {{ $year->kpis_count }} KPI
                                    @if ($division->appraisalYears->where('year', '!=', $year->year)->isNotEmpty())
                                        <form method="POST" action="{{ route('divisions.year.copy', [$division, $year->year]) }}" style="display:inline;margin:0;">
                                            @csrf
                                            <select name="from" aria-label="Tahun sumber">
                                                @foreach ($division->appraisalYears as $source)
                                                    @if ($source->year !== $year->year)
                                                        <option value="{{ $source->year }}">{{ $source->year }}</option>
                                                    @endif
                                                @endforeach
                                            </select>
                                            <button type="submit" class="btn">Salin master dari tahun</button>
                                        </form>
                                    @endif
                                </div>
                            @empty
                                <span class="muted">-</span>
                            @endforelse
                            <form method="POST" action="{{ route('divisions.year.store', $division) }}" style="display:flex;gap:8px;align-items:center;margin-top:6px;">
                                @csrf
                                <input type="number" name="year" min="2000" max="2100" required placeholder="Tahun" aria-label="Tahun baru">
                                <button type="submit" class="btn">Tambah tahun</button>
                            </form>
                        </td>
                        <td>
                            <a class="btn" href="{{ route('divisions.edit', $division) }}">Edit</a>
                            <form method="POST" action="{{ route('divisions.destroy', $division) }}" style="display:inline;margin:0;" onsubmit="return confirm('Hapus divisi {{ $division->code }}?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="muted">Belum ada divisi.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
