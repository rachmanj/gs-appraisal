@php
    $isReadOnly = $year->isArchived();
@endphp

@if ($modal ?? false)
    <div data-modal-title hidden>Nilai Tahunan — {{ $kpi->plan_activity }}</div>
    <p class="muted">
        {{ $kpi->category?->name }} ·
        {{ $kpi->plan_activity }} ·
        Satuan {{ $kpi->satuan ?: '-' }}
        @if ($kpi->target_month !== null)
            · Target {{ \App\Support\IndonesianMonth::numberToName($kpi->target_month) }}
        @elseif ($kpi->target_number !== null)
            · Target {{ \App\Support\NumberFormat::trim((string) $kpi->target_number) }}
        @endif
    </p>
@endif

@if ($isReadOnly)
    <div class="alert alert-warning">
        Tahun diarsipkan — baca saja. Buka arsip (admin) untuk mengisi.
    </div>
@endif

<div class="tabs" data-tabs>
    <div class="tab-list" role="tablist" aria-label="Isian Nilai Tahunan">
        <button type="button" class="tab" role="tab" id="tab-form" aria-controls="panel-form" aria-selected="true">Realisasi</button>
        <button type="button" class="tab" role="tab" id="tab-riwayat" aria-controls="panel-riwayat" aria-selected="false" tabindex="-1">Riwayat ({{ count($history) }})</button>
    </div>

    <div class="tab-panel" role="tabpanel" id="panel-form" aria-labelledby="tab-form" data-tab-panel="form">
        @if (! $isReadOnly)
            <form method="POST" action="{{ route('matrix.annual.update', $kpi) }}" data-cell-form>
                @csrf
                @method('PUT')

                <label for="realisasi">Realisasi</label>
                <input type="number" step="any" id="realisasi" name="realisasi"
                       value="{{ old('realisasi', $kpi->annual_realisasi !== null ? \App\Support\NumberFormat::trim((string) $kpi->annual_realisasi) : '') }}">

                <div style="margin-top: 16px; display: flex; gap: 8px;">
                    <button type="submit" class="btn btn-primary">Simpan</button>
                    @if ($modal ?? false)
                        <button type="button" class="btn" data-modal-close>Batal</button>
                    @endif
                </div>
            </form>
        @else
            <p>
                Realisasi:
                @if ($kpi->annual_realisasi !== null)
                    {{ \App\Support\NumberFormat::trim((string) $kpi->annual_realisasi) }}
                @else
                    -
                @endif
            </p>
        @endif
    </div>

    <div class="tab-panel" role="tabpanel" id="panel-riwayat" aria-labelledby="tab-riwayat" data-tab-panel="riwayat">
        @forelse ($history as $log)
            <div class="list-row">
                <strong>{{ $log->field }}</strong>
                :
                <span class="muted">{{ $log->old_value === null ? '∅' : $log->old_value }}</span>
                →
                <span>{{ $log->new_value === null ? '∅' : $log->new_value }}</span>
                <div class="muted" style="font-size: 12px;">
                    {{ $log->user?->name ?? '-' }} · {{ $log->created_at?->format('d M Y H:i') }}
                </div>
            </div>
        @empty
            <p class="muted">Belum ada perubahan tercatat.</p>
        @endforelse
    </div>
</div>
