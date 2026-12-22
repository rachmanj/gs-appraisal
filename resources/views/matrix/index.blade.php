@extends('layouts.app')

@section('title', 'Matriks KPI '.$appraisalYear->year.' — GS Appraisal')

@section('main_class', 'wide')

@section('content')
    <h1>Matriks KPI {{ $appraisalYear->year }}</h1>

    <p class="muted">
        {{ $appraisalYear->division?->name }}
        @if ($appraisalYear->isArchived())
            <span class="badge badge-archived">Arsip</span>
        @else
            <span class="badge badge-open">Berjalan</span>
        @endif
    </p>

    @if ($appraisalYear->isArchived())
        <div class="alert alert-warning">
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
                                        <a href="{{ route('matrix.cell', [$kpi->id, $m]) }}" data-cell-modal>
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
