@php
    $isMonth = strtoupper(trim((string) $kpi->satuan)) === 'MONTH';
    $isReadOnly = $year->isArchived();
    $monthName = \App\Support\IndonesianMonth::numberToName($month);
@endphp

@if ($modal ?? false)
    <div data-modal-title hidden>Isian KPI — {{ $monthName }} {{ $year->year }}</div>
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
    <div class="tab-list" role="tablist" aria-label="Isian KPI">
        <button type="button" class="tab" role="tab" id="tab-form" aria-controls="panel-form" aria-selected="true">Realisasi &amp; Remarks</button>
        <button type="button" class="tab" role="tab" id="tab-bukti" aria-controls="panel-bukti" aria-selected="false" tabindex="-1">Bukti ({{ count($evidenceFiles) }})</button>
        <button type="button" class="tab" role="tab" id="tab-riwayat" aria-controls="panel-riwayat" aria-selected="false" tabindex="-1">Riwayat ({{ count($history) }})</button>
    </div>

    <div class="tab-panel" role="tabpanel" id="panel-form" aria-labelledby="tab-form" data-tab-panel="form">
        @if (! $isReadOnly)
            <form method="POST" action="{{ route('matrix.cell.update', [$kpi->id, $month]) }}" data-cell-form>
                @csrf
                @method('PUT')

                @if ($isMonth)
                    <label for="realisasi_month">Realisasi (bulan)</label>
                    <select id="realisasi_month" name="realisasi_month">
                        <option value="">— pilih —</option>
                        @for ($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" @selected((int) old('realisasi_month', $value?->realisasi_month) === $m)>
                                {{ \App\Support\IndonesianMonth::numberToName($m) }}
                            </option>
                        @endfor
                    </select>
                @else
                    <label for="realisasi">Realisasi</label>
                    <input type="number" step="any" id="realisasi" name="realisasi"
                           value="{{ old('realisasi', $value?->realisasi !== null ? \App\Support\NumberFormat::trim((string) $value->realisasi) : '') }}">
                @endif

                <label for="remarks">Remarks</label>
                <textarea id="remarks" name="remarks" rows="3">{{ old('remarks', $value?->remarks) }}</textarea>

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
                @if ($value?->realisasi_month !== null)
                    {{ \App\Support\IndonesianMonth::numberToName((int) $value->realisasi_month) }}
                @elseif ($value?->realisasi !== null)
                    {{ \App\Support\NumberFormat::trim((string) $value->realisasi) }}
                @else
                    -
                @endif
            </p>
            <p>Remarks: {{ $value?->remarks ?: '-' }}</p>
        @endif
    </div>

    <div class="tab-panel" role="tabpanel" id="panel-bukti" aria-labelledby="tab-bukti" data-tab-panel="bukti">
        @if (! $isReadOnly)
            <form method="POST" action="{{ route('evidence.store', [$kpi->id, $month]) }}" enctype="multipart/form-data" data-evidence-form>
                @csrf
                <div class="paste-zone" tabindex="0" data-evidence-paste-zone>
                    <label for="bukti">Unggah bukti (jpg, jpeg, png, pdf, xls, xlsx; maks 10 MB per file)</label>
                    <input type="file" id="bukti" name="bukti[]" multiple>
                    <p class="muted" style="margin: 6px 0 0; font-size: 12px;">Pilih file, atau tempel (Ctrl+V) gambar/screenshot di sini.</p>
                </div>
                <div class="paste-list" data-evidence-paste-list hidden>
                    <strong>Siap diunggah</strong>
                    <ul class="paste-list-items"></ul>
                </div>
                <p class="muted" role="status" data-evidence-paste-message></p>
                <div style="margin-top: 12px;">
                    <button type="submit" class="btn btn-primary">Unggah</button>
                </div>
            </form>
        @endif

        @forelse ($evidenceFiles as $file)
            <div class="list-item">
                <div>
                    <strong>{{ $file->original_name }}</strong>
                    <span class="muted">({{ number_format($file->size / 1024, 1) }} KB)</span>
                    <div class="muted" style="font-size: 12px;">
                        {{ $file->uploadedBy?->name ?? '-' }} · {{ \App\Support\Waktu::wita($file->uploaded_at, 'd M Y H:i') }}
                    </div>
                </div>
                @if (! $isReadOnly && ($file->uploaded_by === auth()->id() || auth()->user()->isAdmin()))
                    <form method="POST" action="{{ route('evidence.destroy', $file->id) }}" data-evidence-delete>
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger" @if(! ($modal ?? false)) onclick="return confirm('Hapus bukti ini?');" @endif>Hapus</button>
                    </form>
                @endif
                <a class="btn btn-small" href="{{ route('evidence.show', $file) }}" target="_blank" rel="noopener">Lihat</a>
            </div>
        @empty
            <p class="muted">Belum ada bukti untuk bulan ini.</p>
        @endforelse
    </div>

    <div class="tab-panel" role="tabpanel" id="panel-riwayat" aria-labelledby="tab-riwayat" data-tab-panel="riwayat">
        @forelse ($history as $log)
            <div class="list-row">
                <strong>{{ $log->field }}</strong>
                @if ($log->month !== null)
                    · {{ \App\Support\IndonesianMonth::numberToName($log->month) }}
                @endif
                :
                <span class="muted">{{ $log->old_value === null ? '∅' : $log->old_value }}</span>
                →
                <span>{{ $log->new_value === null ? '∅' : $log->new_value }}</span>
                <div class="muted" style="font-size: 12px;">
                    {{ $log->user?->name ?? '-' }} · {{ \App\Support\Waktu::wita($log->created_at, 'd M Y H:i') }}
                </div>
            </div>
        @empty
            <p class="muted">Belum ada perubahan tercatat.</p>
        @endforelse
    </div>
</div>
