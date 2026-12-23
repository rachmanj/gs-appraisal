@extends('layouts.app')

@section('title', 'Riwayat Perubahan — GS Appraisal')

@section('content')
    <h1>Riwayat Perubahan</h1>

    <div class="card">
        <form method="GET" action="{{ route('history.index') }}" style="display: grid; grid-template-columns: repeat(6, 1fr); gap: 12px; align-items: end;">
            <div>
                <label for="year">Tahun</label>
                <select id="year" name="year">
                    <option value="">Semua</option>
                    @foreach ($years as $year)
                        <option value="{{ $year->year }}" @selected(request('year') == (string) $year->year)>{{ $year->year }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="kpi_id">KPI</label>
                <select id="kpi_id" name="kpi_id">
                    <option value="">Semua</option>
                    @foreach ($kpis as $kpi)
                        <option value="{{ $kpi->id }}" @selected(request('kpi_id') == (string) $kpi->id)>
                            {{ $kpi->year?->year }} — {{ $kpi->plan_activity }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="user_id">Pengguna</label>
                <select id="user_id" name="user_id">
                    <option value="">Semua</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected(request('user_id') == (string) $user->id)>{{ $user->username }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="field">Field</label>
                <select id="field" name="field">
                    <option value="">Semua</option>
                    @foreach (\App\Http\Controllers\HistoryController::FIELDS as $field)
                        <option value="{{ $field }}" @selected(request('field') === $field)>{{ $field }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="per_page">Baris per halaman</label>
                <select id="per_page" name="per_page">
                    @foreach ($perPageOptions as $opt)
                        <option value="{{ $opt }}" @selected($perPage === $opt)>{{ $opt }} / halaman</option>
                    @endforeach
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="width: 100%;">Filter</button>
            </div>
        </form>
    </div>

    <div style="overflow-x: auto;">
        <table>
            <thead>
                <tr>
                    <th>Waktu (WITA)</th>
                    <th>Pengguna</th>
                    <th>Tahun</th>
                    <th>KPI</th>
                    <th>Field</th>
                    <th>Nilai Lama → Baru</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $log)
                    <tr>
                        <td>{{ \App\Support\Waktu::wita($log->created_at) }}</td>
                        <td>{{ $log->user?->username ?? '-' }}</td>
                        <td>{{ $log->year?->year ?? '-' }}</td>
                        <td>{{ $log->kpi?->plan_activity ?? '-' }}</td>
                        <td>{{ $log->field }}</td>
                        <td>
                            @if ($log->field === 'master' && !\App\Support\ChangeLogPresenter::isRaw($log))
                                @foreach (\App\Support\ChangeLogPresenter::rows($log) as $row)
                                    <div style="overflow-wrap: anywhere;">
                                        @if ($row['from'] === '' && $row['to'] === '')
                                            {{ $row['label'] }}
                                        @else
                                            <strong>{{ $row['label'] }}</strong>: {{ $row['from'] }} → {{ $row['to'] }}
                                        @endif
                                    </div>
                                @endforeach
                            @else
                                <div style="overflow-wrap: anywhere;">
                                    <code>{{ $log->old_value ?? '∅' }}</code>
                                    →
                                    <code>{{ $log->new_value ?? '∅' }}</code>
                                </div>
                            @endif
                        </td>
                        <td>
                            @if ($log->year)
                                <a class="btn" href="{{ route('summary.show', $log->year->year) }}">Ringkasan</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="muted">Belum ada riwayat perubahan.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $logs->links('partials.pagination') }}
@endsection
