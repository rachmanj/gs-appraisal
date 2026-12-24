@extends('layouts.app')

@section('title', 'Anggota Tim — ' . ($division?->name ?? 'GS Appraisal'))

@section('content')
    @php $isAdminUser = auth()->user()->isAdmin(); @endphp

    <h1>Anggota Tim{{ $division ? ' — ' . $division->name : '' }}</h1>

    @if ($division === null)
        <p class="muted">Belum ada divisi.</p>
    @else
        <div class="card">
            <h2>Tambah Anggota</h2>

            <form method="GET" action="{{ route('team.index') }}" style="display: flex; gap: 12px; align-items: end; margin-bottom: 12px;">
                @if ($isAdminUser)
                    <input type="hidden" name="division" value="{{ $division->id }}">
                @endif
                <div style="flex: 1;">
                    <label for="q">Cari karyawan</label>
                    <input type="text" id="q" name="q" value="{{ $q }}" placeholder="Nama atau NIK">
                </div>
                <button type="submit" class="btn">Cari</button>
            </form>

            @if ($heroFailed)
                <p class="muted">Daftar karyawan HERO tidak dapat dimuat, coba lagi nanti.</p>
            @endif

            <form method="POST" action="{{ route('team.store') }}" style="display: flex; gap: 12px; align-items: end;">
                @csrf
                @if ($isAdminUser)
                    <input type="hidden" name="division" value="{{ $division->id }}">
                @endif
                <div style="flex: 1;">
                    <label for="nik">Karyawan</label>
                    <select id="nik" name="nik" required>
                        <option value="">Pilih karyawan</option>
                        @foreach ($candidates as $candidate)
                            <option value="{{ $candidate['nik'] }}" @selected(old('nik') === $candidate['nik'])>
                                {{ $candidate['name'] }} — {{ $candidate['nik'] }} — {{ $candidate['department'] }} / {{ $candidate['position'] }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Tambah anggota</button>
            </form>
        </div>

        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th>Nama</th>
                        <th>Username</th>
                        <th>NIK</th>
                        <th>Jabatan / Department</th>
                        <th>Status</th>
                        <th>Terakhir masuk</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($members as $member)
                        <tr>
                            <td>{{ $member->name }}</td>
                            <td>{{ $member->username }}</td>
                            <td>{{ $member->nik ?? '-' }}</td>
                            <td>
                                @if ($member->nik && isset($heroByNik[$member->nik]))
                                    {{ $heroByNik[$member->nik]['position'] }} / {{ $heroByNik[$member->nik]['department'] }}
                                @else
                                    -
                                @endif
                            </td>
                            <td>{{ $member->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                            <td>{{ \App\Support\Waktu::wita($member->last_login_at) }}</td>
                            <td>
                                @if ($member->id !== auth()->user()->id)
                                    <form method="POST" action="{{ $member->is_active ? route('team.deactivate', $member) : route('team.activate', $member) }}" style="display:inline;margin:0;">
                                        @csrf
                                        @if ($isAdminUser)
                                            <input type="hidden" name="division" value="{{ $division->id }}">
                                        @endif
                                        @if ($member->is_active)
                                            <button type="submit" class="btn btn-danger">Nonaktifkan</button>
                                        @else
                                            <button type="submit" class="btn">Aktifkan</button>
                                        @endif
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="muted">Belum ada anggota.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
@endsection
