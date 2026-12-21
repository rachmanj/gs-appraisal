@extends('layouts.app')

@section('title', 'Matriks KPI '.$appraisalYear->year.' — GS Appraisal')

@section('content')
    @if ($errors->any())
        <div class="alert alert-error">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    <style>
        .matrix-wrap { overflow: auto; max-height: 78vh; border: 1px solid #d1d5db; background: #fff; }
        table.matrix { border-collapse: separate; border-spacing: 0; width: max-content; min-width: 100%; }
        table.matrix th, table.matrix td { border: 1px solid #e5e7eb; padding: 6px 8px; font-size: 13px; }
        table.matrix thead th { position: sticky; top: 0; background: #1f2937; color: #fff; z-index: 7; white-space: nowrap; }
        table.matrix th.m, table.matrix td.m { min-width: 92px; text-align: right; }
        .cat { position: sticky; left: 0; width: 150px; min-width: 150px; max-width: 150px; background: #eef2ff; font-weight: 600; z-index: 4; }
        .plan { position: sticky; left: 150px; width: 300px; min-width: 300px; max-width: 300px; background: #fff; z-index: 4; }
        .sat { position: sticky; left: 450px; width: 80px; min-width: 80px; max-width: 80px; background: #fff; z-index: 4; text-align: center; }
        .ind { position: sticky; left: 530px; width: 80px; min-width: 80px; max-width: 80px; background: #fff; z-index: 4; text-align: center; }
        .tgt { position: sticky; left: 610px; width: 80px; min-width: 80px; max-width: 80px; background: #fff; z-index: 4; text-align: right; }
        table.matrix thead th.cat, table.matrix thead th.plan, table.matrix thead th.sat, table.matrix thead th.ind, table.matrix thead th.tgt { background: #1f2937; color: #fff; z-index: 8; }
        table.matrix td.m a { display: block; text-decoration: none; color: inherit; min-height: 18px; }
        table.matrix td.m a:hover { background: #eff6ff; }
        .cell-value { font-variant-numeric: tabular-nums; }
        .cell-meta { display: block; margin-top: 3px; font-size: 11px; color: #6b7280; text-align: right; }
        .file-badge { display: inline-block; background: #e0e7ff; color: #3730a3; border-radius: 4px; padding: 0 6px; font-size: 11px; }
        .remark-mark { color: #b45309; font-weight: 700; }
        .empty { color: #d1d5db; }
    </style>

    <h1>Matriks KPI {{ $appraisalYear->year }}</h1>

    <p class="muted">
        {{ $appraisalYear->division?->name }}
        @if ($appraisalYear->isArchived())
            <span class="badge badge-archived">Arsip</span>
        @else
            <span class="badge badge-open">Berjalan</span>
        @endif
        @if (auth()->user()->isAdmin())
            <a class="btn" style="margin-left: 12px;" href="{{ route('years.show', $appraisalYear->year) }}">Master KPI</a>
        @endif
        <a class="btn" style="margin-left: 12px;" href="{{ route('summary.show', $appraisalYear->year) }}">Ringkasan</a>
    </p>

    @if ($appraisalYear->isArchived())
        <div class="alert" style="background: #fef3c7; color: #92400e; margin-bottom: 16px;">
            Tahun diarsipkan — tampilan baca saja. Buka arsip (admin) untuk mengisi kembali.
        </div>
    @endif

    <div class="matrix-wrap">
        <table class="matrix">
            <thead>
                <tr>
                    <th class="cat">Kategori</th>
                    <th class="plan">Plan Activity</th>
                    <th class="sat">Satuan</th>
                    <th class="ind">Indikator</th>
                    <th class="tgt">Target</th>
                    @for ($m = 1; $m <= 12; $m++)
                        <th class="m">{{ \App\Support\IndonesianMonth::numberToName($m) }}</th>
                    @endfor
                </tr>
            </thead>
            <tbody>
                @foreach ($appraisalYear->categories as $category)
                    @foreach ($category->kpis as $kpi)
                        <tr>
                            <td class="cat">{{ $category->name }}</td>
                            <td class="plan">{{ $kpi->plan_activity }}</td>
                            <td class="sat">{{ $kpi->satuan }}</td>
                            <td class="ind">{{ $kpi->indikator }}</td>
                            <td class="tgt">
                                @if ($kpi->target_month !== null)
                                    {{ \App\Support\IndonesianMonth::numberToName($kpi->target_month) }}
                                @elseif ($kpi->target_number !== null)
                                    {{ \App\Support\NumberFormat::trim((string) $kpi->target_number) }}
                                @else
                                    <span class="muted">-</span>
                                @endif
                            </td>
                            @for ($m = 1; $m <= 12; $m++)
                                @php
                                    $value = $valuesByKpi->get($kpi->id)?->get($m);
                                    $evidenceCount = $evidenceByKpi->get($kpi->id)?->get($m) ?? 0;
                                    $display = null;
                                    if ($value) {
                                        if ($value->realisasi_month !== null) {
                                            $display = \App\Support\IndonesianMonth::numberToName((int) $value->realisasi_month);
                                        } elseif ($value->realisasi !== null) {
                                            $display = \App\Support\NumberFormat::trim((string) $value->realisasi);
                                        }
                                    }
                                    $hasRemarks = $value && $value->remarks !== null;
                                @endphp
                                <td class="m">
                                    @if ($appraisalYear->isArchived())
                                        <span class="cell-value">{{ $display ?? '' }}</span>
                                    @else
                                        <a href="{{ route('matrix.cell', [$kpi->id, $m]) }}">
                                            <span class="cell-value {{ $display === null ? 'empty' : '' }}">{{ $display ?? '—' }}</span>
                                        </a>
                                    @endif
                                    <span class="cell-meta">
                                        @if ($evidenceCount > 0)
                                            <span class="file-badge">{{ $evidenceCount }} bukti</span>
                                        @endif
                                        @if ($hasRemarks)
                                            <span class="remark-mark" title="{{ $value->remarks }}">*</span>
                                        @endif
                                    </span>
                                </td>
                            @endfor
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
