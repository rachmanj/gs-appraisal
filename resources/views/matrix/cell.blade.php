@extends('layouts.app')

@section('title', 'Isian KPI Bulan '.$month.' — GS Appraisal')

@php
    $isMonth = strtoupper(trim((string) $kpi->satuan)) === 'MONTH';
    $isReadOnly = $year->isArchived();
@endphp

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

    <h1>Isian KPI — {{ \App\Support\IndonesianMonth::numberToName($month) }} {{ $year->year }}</h1>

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

    @if ($isReadOnly)
        <div class="alert" style="background: #fef3c7; color: #92400e; margin-bottom: 16px;">
            Tahun diarsipkan — baca saja. Buka arsip (admin) untuk mengisi.
        </div>
    @endif

    <div class="card">
        <h2>Realisasi &amp; Remarks</h2>

        @if (! $isReadOnly)
            <form method="POST" action="{{ route('matrix.cell.update', [$kpi->id, $month]) }}">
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

                <div style="margin-top: 16px;">
                    <button type="submit" class="btn btn-primary">Simpan</button>
                    <a class="btn" href="{{ route('matrix.index', $year->year) }}">Kembali ke Matriks</a>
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

    <div class="card">
        <h2>Bukti — {{ \App\Support\IndonesianMonth::numberToName($month) }}</h2>

        @if (! $isReadOnly)
            <form method="POST" action="{{ route('evidence.store', [$kpi->id, $month]) }}" enctype="multipart/form-data">
                @csrf
                <label for="bukti">Unggah bukti (jpg, jpeg, png, pdf, xls, xlsx; maks 10 MB per file)</label>
                <input type="file" id="bukti" name="bukti[]" multiple>
                <div style="margin-top: 12px;">
                    <button type="submit" class="btn btn-primary">Unggah</button>
                </div>
            </form>
        @endif

        @forelse ($evidenceFiles as $file)
            <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid #f3f4f6;">
                <div>
                    <strong>{{ $file->original_name }}</strong>
                    <span class="muted">({{ number_format($file->size / 1024, 1) }} KB)</span>
                    <div class="muted" style="font-size: 12px;">
                        {{ $file->uploadedBy?->name ?? '-' }} · {{ $file->uploaded_at?->format('d M Y H:i') }}
                    </div>
                </div>
                @if (! $isReadOnly && ($file->uploaded_by === auth()->id() || auth()->user()->isAdmin()))
                    <form method="POST" action="{{ route('evidence.destroy', $file->id) }}" style="display:inline;">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger" onclick="return confirm('Hapus bukti ini?');">Hapus</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="muted">Belum ada bukti untuk bulan ini.</p>
        @endforelse
    </div>

    <div class="card">
        <h2>Riwayat Perubahan KPI (10 terakhir)</h2>

        @forelse ($history as $log)
            <div style="padding: 6px 0; border-bottom: 1px solid #f3f4f6; font-size: 13px;">
                <strong>{{ $log->field }}</strong>
                @if ($log->month !== null)
                    · {{ \App\Support\IndonesianMonth::numberToName($log->month) }}
                @endif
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
@endsection
