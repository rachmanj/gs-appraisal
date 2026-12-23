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

    <div class="tabs matrix-tabs" data-tabs>
        <div class="tab-list" role="tablist" aria-label="Kategori KPI">
            @foreach ($appraisalYear->categories as $category)
                <button type="button" class="tab" role="tab" id="mtab-{{ $category->id }}"
                    aria-controls="mpanel-{{ $category->id }}"
                    aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                    tabindex="{{ $loop->first ? '0' : '-1' }}">
                    {{ $category->name }} ({{ $category->kpis->count() }})
                </button>
            @endforeach
        </div>

        @foreach ($appraisalYear->categories as $category)
            @php
                $isAnnualCategory = $category->kpis->isNotEmpty()
                    && $category->kpis->every(fn ($k) => (bool) $k->is_annual);
            @endphp
            <div class="tab-panel" role="tabpanel" id="mpanel-{{ $category->id }}"
                aria-labelledby="mtab-{{ $category->id }}" data-tab-panel="cat-{{ $category->id }}">
                <div class="matrix-wrap">
                    <table class="matrix">
                        <thead>
                            <tr>
                                <th class="no">No</th>
                                <th class="plan">Plan Activity</th>
                                <th class="sat">Satuan</th>
                                <th class="ind">Indikator</th>
                                <th class="tgt">Target</th>
                                <th class="score">Score</th>
                                @if ($isAnnualCategory)
                                    <th class="m ytd">YTD</th>
                                @else
                                    @for ($m = 1; $m <= 12; $m++)
                                        <th class="m">{{ \App\Support\IndonesianMonth::numberToName($m) }}</th>
                                    @endfor
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($category->kpis as $kpi)
                                <tr>
                                    <td class="no">{{ $loop->iteration }}</td>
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
                                    @php $score = $scoresByKpi[$kpi->id] ?? null; @endphp
                                    <td class="score">
                                        @if ($score === null)
                                            <span class="muted">-</span>
                                        @else
                                            {{ rtrim(rtrim(number_format($score * 100, 2, '.', ''), '0'), '.') }}%
                                        @endif
                                    </td>
                                    @if ($kpi->is_annual)
                                        @if ($isAnnualCategory)
                                            <td class="m annual ytd">
                                                @if ($appraisalYear->isArchived())
                                                    <span class="cell-value">{{ $kpi->annual_realisasi !== null ? \App\Support\NumberFormat::trim((string) $kpi->annual_realisasi) : '—' }}</span>
                                                @else
                                                    <a href="{{ route('matrix.annual', $kpi) }}" data-cell-modal>
                                                        <span class="cell-value {{ $kpi->annual_realisasi === null ? 'empty' : '' }}">{{ $kpi->annual_realisasi !== null ? \App\Support\NumberFormat::trim((string) $kpi->annual_realisasi) : '—' }}</span>
                                                    </a>
                                                @endif
                                            </td>
                                        @else
                                            <td class="m annual" colspan="12">
                                                @if ($appraisalYear->isArchived())
                                                    <span class="cell-value">{{ $kpi->annual_realisasi !== null ? \App\Support\NumberFormat::trim((string) $kpi->annual_realisasi) : '' }}</span>
                                                @else
                                                    <a href="{{ route('matrix.annual', $kpi) }}" data-cell-modal>
                                                        <span class="cell-value {{ $kpi->annual_realisasi === null ? 'empty' : '' }}">{{ $kpi->annual_realisasi !== null ? \App\Support\NumberFormat::trim((string) $kpi->annual_realisasi) : '—' }}</span>
                                                    </a>
                                                @endif
                                            </td>
                                        @endif
                                    @else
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
                                                        <a class="evidence-btn" href="{{ route('matrix.cell.evidence', [$kpi->id, $m]) }}" data-cell-modal title="Lihat bukti">Lihat</a>
                                                    @endif
                                                    @if ($hasRemarks)
                                                        <span class="remark-mark" title="{{ $value->remarks }}">*</span>
                                                    @endif
                                                </span>
                                            </td>
                                        @endfor
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>
@endsection
