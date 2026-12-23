@if ($modal ?? false)
    <div data-modal-title hidden>Bukti — {{ \App\Support\IndonesianMonth::numberToName($month) }} {{ $year->year }}</div>
@endif

<p class="muted">{{ $kpi->category?->name }} · {{ $kpi->plan_activity }}</p>

@forelse ($evidenceFiles as $file)
    <div class="list-item">
        <div>
            <strong>{{ $file->original_name }}</strong>
            <span class="muted">({{ number_format($file->size / 1024, 1) }} KB)</span>
            <div class="muted" style="font-size: 12px;">
                {{ $file->uploadedBy?->name ?? '-' }} · {{ $file->uploaded_at?->format('d M Y H:i') }}
            </div>
            @if (str_starts_with((string) $file->mime, 'image/'))
                <a href="{{ route('evidence.show', $file) }}" target="_blank" rel="noopener">
                    <img class="evidence-thumb" src="{{ route('evidence.show', $file) }}" alt="{{ $file->original_name }}" loading="lazy">
                </a>
            @endif
        </div>
        <div>
            @if (str_starts_with((string) $file->mime, 'image/'))
                <a class="btn btn-small" href="{{ route('evidence.show', $file) }}" target="_blank" rel="noopener">Buka</a>
            @elseif ($file->mime === 'application/pdf')
                <a class="btn btn-small" href="{{ route('evidence.show', $file) }}" target="_blank" rel="noopener">Buka PDF</a>
            @else
                <a class="btn btn-small" href="{{ route('evidence.show', $file) }}" target="_blank" rel="noopener">Unduh</a>
            @endif
        </div>
    </div>
@empty
    <p class="muted">Belum ada bukti untuk bulan ini.</p>
@endforelse
