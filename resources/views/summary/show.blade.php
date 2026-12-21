@extends('layouts.app')

@section('title', 'Ringkasan '.$appraisalYear->year.' — GS Appraisal')

@section('content')
    <h1>Ringkasan &amp; Skor {{ $appraisalYear->year }}</h1>

    <p class="muted">
        {{ $appraisalYear->division?->name }}
        @if ($appraisalYear->isArchived())
            <span class="badge badge-archived">Arsip</span>
        @else
            <span class="badge badge-open">Berjalan</span>
        @endif
    </p>

    <div style="margin-bottom: 16px;">
        <a class="btn" href="{{ route('matrix.index', $appraisalYear->year) }}">Matriks</a>
        <a class="btn" href="{{ route('print.pdf', $appraisalYear->year) }}" target="_blank">Cetak PDF</a>
        <a class="btn" href="{{ route('export.xlsx', $appraisalYear->year) }}">Ekspor</a>
        <a class="btn btn-primary" href="{{ route('home') }}">Beranda</a>
    </div>

    <h2>Tabel KPI</h2>
    <div style="overflow-x: auto;">
        <table>
            <thead>
                <tr>
                    <th>Kategori</th>
                    <th>Plan Activity</th>
                    <th>Satuan</th>
                    <th>Indikator</th>
                    <th>Target</th>
                    <th>Realisasi (F)</th>
                    <th>Score (G)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>{{ $row['category'] }}</td>
                        <td>{{ $row['kpi']->plan_activity }}</td>
                        <td>{{ $row['kpi']->satuan }}</td>
                        <td>{{ $row['kpi']->indikator }}</td>
                        <td>
                            @if ($row['kpi']->target_month !== null)
                                {{ \App\Support\IndonesianMonth::numberToName($row['kpi']->target_month) }}
                            @elseif ($row['kpi']->target_number !== null)
                                {{ \App\Support\NumberFormat::trim((string) $row['kpi']->target_number) }}
                            @else
                                -
                            @endif
                        </td>
                        <td>
                            @if ($row['realisasi'] === null)
                                -
                            @elseif (strtoupper(trim((string) $row['kpi']->satuan)) === 'MONTH')
                                {{ \App\Support\IndonesianMonth::numberToName((int) $row['realisasi']) }}
                            @else
                                {{ rtrim(rtrim(number_format($row['realisasi'], 4, '.', ''), '0'), '.') }}
                            @endif
                        </td>
                        <td>
                            @if ($row['score'] === null)
                                -
                            @else
                                {{ rtrim(rtrim(number_format($row['score'] * 100, 2, '.', ''), '0'), '.') }}%
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <h2>RESULT</h2>
    <div class="card">
        <p><strong>Dept/Div Score:</strong> {{ $result['dept_score'] !== null ? number_format($result['dept_score'], 4) : '-' }}</p>
        <p><strong>Audit Rating Score:</strong> {{ $result['audit_score'] !== null ? number_format($result['audit_score'], 4) : '-' }}</p>
        <p><strong>Bobot:</strong> {{ \App\Support\NumberFormat::trim((string) $appraisalYear->bobot_dept) }} : {{ \App\Support\NumberFormat::trim((string) $appraisalYear->bobot_audit) }}</p>
        <p><strong>Final Scored:</strong> {{ $result['final'] !== null ? number_format($result['final'], 4) : '-' }}</p>
        <p><strong>Rating:</strong> {{ $result['rating'] ?? '-' }}</p>
    </div>

    <h2>Distribusi Rating</h2>
    <table>
        <thead>
            <tr>
                <th>Outstanding</th>
                <th>Exceed</th>
                <th>Meet Expectation</th>
                <th>Need Improvement</th>
                <th>Failed</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $result['distribution']['outstanding'] }}</td>
                <td>{{ $result['distribution']['exceed'] }}</td>
                <td>{{ $result['distribution']['meet_expectation'] }}</td>
                <td>{{ $result['distribution']['need_improvement'] }}</td>
                <td>{{ $result['distribution']['failed'] }}</td>
            </tr>
        </tbody>
    </table>

    <h2>Tanda Tangan</h2>
    <table>
        <thead>
            <tr>
                <th>Dibuat Oleh</th>
                <th>Diperiksa</th>
                <th>Diketahui</th>
                <th>Disetujui Oleh</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <strong>{{ $appraisalYear->manager_name ?: '-' }}</strong><br>
                    Manager<br>
                    {{ $appraisalYear->manager_signed_date?->format('d/m/Y') }}
                </td>
                <td>
                    <strong>{{ $appraisalYear->gm_operation_name ?: '-' }}</strong><br>
                    GM Operation<br>
                    {{ $appraisalYear->gm_operation_signed_date?->format('d/m/Y') }}
                </td>
                <td>
                    <strong>{{ $appraisalYear->finance_director_name ?: '-' }}</strong><br>
                    Direktur Finance<br>
                    {{ $appraisalYear->finance_director_signed_date?->format('d/m/Y') }}
                </td>
                <td>
                    <strong>{{ $appraisalYear->operation_director_name ?: '-' }}</strong><br>
                    Direktur Operasi<br>
                    {{ $appraisalYear->operation_director_signed_date?->format('d/m/Y') }}
                </td>
            </tr>
        </tbody>
    </table>

    @if (auth()->user()->isAdmin() && ! $appraisalYear->isArchived())
        <h2>Edit Tanda Tangan</h2>
        <div class="card">
            <form method="POST" action="{{ route('summary.signatories', $appraisalYear->year) }}">
                @csrf

                <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px;">
                    <div>
                        <label for="manager_name">Nama (Dibuat Oleh)</label>
                        <input type="text" id="manager_name" name="manager_name" value="{{ old('manager_name', $appraisalYear->manager_name) }}">
                        <label for="manager_signed_date">Tanggal</label>
                        <input type="date" id="manager_signed_date" name="manager_signed_date" value="{{ old('manager_signed_date', $appraisalYear->manager_signed_date?->format('Y-m-d')) }}">
                    </div>
                    <div>
                        <label for="gm_operation_name">Nama (Diperiksa)</label>
                        <input type="text" id="gm_operation_name" name="gm_operation_name" value="{{ old('gm_operation_name', $appraisalYear->gm_operation_name) }}">
                        <label for="gm_operation_signed_date">Tanggal</label>
                        <input type="date" id="gm_operation_signed_date" name="gm_operation_signed_date" value="{{ old('gm_operation_signed_date', $appraisalYear->gm_operation_signed_date?->format('Y-m-d')) }}">
                    </div>
                    <div>
                        <label for="finance_director_name">Nama (Diketahui)</label>
                        <input type="text" id="finance_director_name" name="finance_director_name" value="{{ old('finance_director_name', $appraisalYear->finance_director_name) }}">
                        <label for="finance_director_signed_date">Tanggal</label>
                        <input type="date" id="finance_director_signed_date" name="finance_director_signed_date" value="{{ old('finance_director_signed_date', $appraisalYear->finance_director_signed_date?->format('Y-m-d')) }}">
                    </div>
                    <div>
                        <label for="operation_director_name">Nama (Disetujui Oleh)</label>
                        <input type="text" id="operation_director_name" name="operation_director_name" value="{{ old('operation_director_name', $appraisalYear->operation_director_name) }}">
                        <label for="operation_director_signed_date">Tanggal</label>
                        <input type="date" id="operation_director_signed_date" name="operation_director_signed_date" value="{{ old('operation_director_signed_date', $appraisalYear->operation_director_signed_date?->format('Y-m-d')) }}">
                    </div>
                </div>

                <div style="margin-top: 16px;">
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    @endif
@endsection
