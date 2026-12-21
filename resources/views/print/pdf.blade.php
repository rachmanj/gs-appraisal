<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #212529; margin: 0; }
        .header { text-align: center; margin-bottom: 8px; }
        .header h1 { font-size: 14px; margin: 0 0 4px; letter-spacing: 1px; }
        .header .meta { font-size: 9px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        th, td { border: 1px solid #000; padding: 3px 4px; text-align: left; vertical-align: top; }
        th { background: #f8f9fa; font-weight: bold; }
        .category-row td { background: #eef1f4; font-weight: bold; }
        .center { text-align: center; }
        .right { text-align: right; }
        .result-grid { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .result-grid td { border: 1px solid #000; padding: 4px 6px; }
        .signatures td { height: 60px; vertical-align: top; }
        .signatures .title { font-weight: bold; }
        .signatures .date { margin-top: 24px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>PERFORMANCE APPRAISAL</h1>
        <div class="meta">
            Divisi: {{ $appraisalYear->division?->name ?? '-' }} &nbsp;|&nbsp; Tahun: {{ $appraisalYear->year }}
        </div>
        <div class="meta">
            Manager: {{ $appraisalYear->manager_name ?: '-' }}
            &nbsp;|&nbsp; GM Operation: {{ $appraisalYear->gm_operation_name ?: '-' }}
            &nbsp;|&nbsp; Direktur Finance: {{ $appraisalYear->finance_director_name ?: '-' }}
            &nbsp;|&nbsp; Direktur Operasi: {{ $appraisalYear->operation_director_name ?: '-' }}
        </div>
    </div>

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
                    <td class="center">{{ $row['kpi']->satuan }}</td>
                    <td class="center">{{ $row['kpi']->indikator }}</td>
                    <td class="center">
                        @if ($row['kpi']->target_month !== null)
                            {{ \App\Support\IndonesianMonth::numberToName($row['kpi']->target_month) }}
                        @elseif ($row['kpi']->target_number !== null)
                            {{ \App\Support\NumberFormat::trim((string) $row['kpi']->target_number) }}
                        @else
                            -
                        @endif
                    </td>
                    <td class="right">
                        @if ($row['realisasi'] === null)
                            -
                        @elseif (strtoupper(trim((string) $row['kpi']->satuan)) === 'MONTH')
                            {{ \App\Support\IndonesianMonth::numberToName((int) $row['realisasi']) }}
                        @else
                            {{ rtrim(rtrim(number_format($row['realisasi'], 4, '.', ''), '0'), '.') }}
                        @endif
                    </td>
                    <td class="right">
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

    <h2>RESULT</h2>
    <table class="result-grid">
        <tr>
            <td><strong>Dept/Div Score:</strong> {{ $result['dept_score'] !== null ? number_format($result['dept_score'], 4) : '-' }}</td>
            <td><strong>Audit Rating Score:</strong> {{ $result['audit_score'] !== null ? number_format($result['audit_score'], 4) : '-' }}</td>
        </tr>
        <tr>
            <td><strong>Bobot:</strong> {{ \App\Support\NumberFormat::trim((string) $appraisalYear->bobot_dept) }} : {{ \App\Support\NumberFormat::trim((string) $appraisalYear->bobot_audit) }}</td>
            <td><strong>Final Scored:</strong> {{ $result['final'] !== null ? number_format($result['final'], 4) : '-' }}</td>
        </tr>
        <tr>
            <td colspan="2"><strong>Rating:</strong> {{ $result['rating'] ?? '-' }}</td>
        </tr>
    </table>

    <h2>Distribusi Rating</h2>
    <table>
        <thead>
            <tr>
                <th class="center">OUTSTANDING</th>
                <th class="center">EXCEED</th>
                <th class="center">MEET EXPECTATION</th>
                <th class="center">NEED IMPROVEMENT</th>
                <th class="center">FAILED</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="center">{{ $result['distribution']['outstanding'] }}</td>
                <td class="center">{{ $result['distribution']['exceed'] }}</td>
                <td class="center">{{ $result['distribution']['meet_expectation'] }}</td>
                <td class="center">{{ $result['distribution']['need_improvement'] }}</td>
                <td class="center">{{ $result['distribution']['failed'] }}</td>
            </tr>
        </tbody>
    </table>

    <h2>Tanda Tangan</h2>
    <table class="signatures">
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
                    <div class="title">{{ $appraisalYear->manager_name ?: '-' }}</div>
                    <div>Manager</div>
                    <div class="date">{{ $appraisalYear->manager_signed_date?->format('d/m/Y') }}</div>
                </td>
                <td>
                    <div class="title">{{ $appraisalYear->gm_operation_name ?: '-' }}</div>
                    <div>GM Operation</div>
                    <div class="date">{{ $appraisalYear->gm_operation_signed_date?->format('d/m/Y') }}</div>
                </td>
                <td>
                    <div class="title">{{ $appraisalYear->finance_director_name ?: '-' }}</div>
                    <div>Direktur Finance</div>
                    <div class="date">{{ $appraisalYear->finance_director_signed_date?->format('d/m/Y') }}</div>
                </td>
                <td>
                    <div class="title">{{ $appraisalYear->operation_director_name ?: '-' }}</div>
                    <div>Direktur Operasi</div>
                    <div class="date">{{ $appraisalYear->operation_director_signed_date?->format('d/m/Y') }}</div>
                </td>
            </tr>
        </tbody>
    </table>
</body>
</html>
