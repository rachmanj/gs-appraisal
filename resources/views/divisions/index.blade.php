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

    <section class="danger-zone">
        <h2>Zona berbahaya</h2>
        <p>Menghapus semua data tahun tujuan secara permanen. Tindakan ini tercatat dan tidak bisa dibatalkan tanpa snapshot.</p>

        @foreach ($divisions as $division)
            <div class="danger-card">
                <h3>{{ $division->code }} — {{ $division->name }}</h3>

                <h4>Salin master</h4>
                @php
                    $yearsSorted = $division->appraisalYears->sortBy('year')->values();
                    $yearValues = $yearsSorted->pluck('year')->map(fn ($y) => (int) $y)->values();
                @endphp
                @forelse ($yearsSorted as $year)
                    @php
                        $smaller = $yearValues->filter(fn ($y) => $y < (int) $year->year)->values();
                        $from = $smaller->isNotEmpty() ? $smaller->last() : null;
                    @endphp
                    <div class="list-row">
                        Tahun {{ $year->year }}
                        @if ($from !== null)
                            <a class="btn btn-danger btn-small" href="{{ route('divisions.year.copy.confirm', [$division, $year->year]) }}?from={{ $from }}">Salin master dari tahun {{ $from }}</a>
                        @else
                            <span class="muted">Tidak ada tahun sumber yang bisa disalin.</span>
                        @endif
                    </div>
                @empty
                    <p class="muted">Belum ada tahun.</p>
                @endforelse

                <h4>Riwayat snapshot</h4>
                @forelse ($division->snapshots as $snapshot)
                    <div class="list-item">
                        <div>
                            {{ \App\Support\Waktu::wita($snapshot->created_at) }}
                            · {{ $snapshot->from_year }} → {{ $snapshot->year }}
                            · {{ $snapshot->row_counts['kpis'] ?? 0 }} KPI
                            · {{ $snapshot->row_counts['kpi_month_values'] ?? 0 }} nilai
                            · {{ $snapshot->row_counts['evidence_files'] ?? 0 }} bukti
                            · oleh {{ $snapshot->createdBy?->username ?? '-' }}
                            @if ($snapshot->restored_at)
                                <span class="badge badge-open">Sudah dipulihkan</span>
                            @else
                                <span class="badge badge-archived">Belum dipulihkan</span>
                            @endif
                        </div>
                        <a class="btn btn-danger btn-small" href="{{ route('divisions.snapshot.restore.confirm', [$division, $snapshot]) }}">Pulihkan</a>
                    </div>
                @empty
                    <p class="muted">Belum ada snapshot.</p>
                @endforelse

                <div style="margin-top: 16px;">
                    <a class="btn btn-danger" href="{{ route('divisions.destroy.confirm', $division) }}">Hapus divisi</a>
                </div>
            </div>
        @endforeach
    </section>
@endsection
