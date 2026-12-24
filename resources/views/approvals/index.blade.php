@extends('layouts.app')

@section('title', 'Persetujuan Perubahan Master — GS Appraisal')

@section('content')
    <h1>Persetujuan Perubahan Master</h1>

    <h2>Menunggu Persetujuan</h2>

    <div style="overflow-x: auto;">
        <table>
            <thead>
                <tr>
                    <th>KPI</th>
                    <th>Tahun</th>
                    <th>Perubahan</th>
                    <th>Alasan</th>
                    <th>Pengaju</th>
                    <th>Waktu (WITA)</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pending as $mcr)
                    <tr>
                        <td>
                            @if ($mcr->type === 'year_copy')
                                Salin master {{ $mcr->payload['from'] ?? '-' }} → {{ $mcr->payload['to'] ?? '-' }}
                            @else
                                {{ $mcr->kpi?->plan_activity ?? '-' }}
                            @endif
                        </td>
                        <td>{{ $mcr->year?->year ?? '-' }}</td>
                        <td>
                            @if ($mcr->type === 'year_copy')
                                @php $copyCounts = $mcr->payload['counts'] ?? []; @endphp
                                <div style="overflow-wrap: anywhere;">
                                    <strong>Salin master {{ $mcr->payload['from'] ?? '-' }} → {{ $mcr->payload['to'] ?? '-' }}</strong>
                                    ({{ $copyCounts['kpis'] ?? 0 }} KPI, {{ $copyCounts['kategori'] ?? 0 }} kategori, {{ $copyCounts['nilai'] ?? 0 }} nilai bulan, {{ $copyCounts['bukti'] ?? 0 }} bukti, {{ $copyCounts['riwayat'] ?? 0 }} riwayat perubahan akan diganti)
                                </div>
                            @else
                                @foreach (\App\Support\ChangeLogPresenter::masterDiff($mcr->payload['before'] ?? [], $mcr->payload['after'] ?? []) as $row)
                                    <div style="overflow-wrap: anywhere;">
                                        <strong>{{ $row['label'] }}</strong>: {{ $row['from'] }} → {{ $row['to'] }}
                                    </div>
                                @endforeach
                            @endif
                        </td>
                        <td>{{ $mcr->reason }}</td>
                        <td>{{ $mcr->requestedBy?->username ?? '-' }}</td>
                        <td>{{ \App\Support\Waktu::wita($mcr->created_at) }}</td>
                        <td>
                            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                                <form method="POST" action="{{ route('approval.approve', $mcr) }}" style="display:inline;margin:0;">
                                    @csrf
                                    <button type="submit" class="btn btn-primary">Setujui</button>
                                </form>
                                <details>
                                    <summary class="btn btn-small" style="cursor:pointer;">Tolak</summary>
                                    <form method="POST" action="{{ route('approval.reject', $mcr) }}" style="margin-top:8px;">
                                        @csrf
                                        <label for="review_note_{{ $mcr->id }}">Alasan penolakan</label>
                                        <textarea id="review_note_{{ $mcr->id }}" name="review_note" rows="2" required minlength="3" maxlength="2000"></textarea>
                                        <div style="margin-top:8px;">
                                            <button type="submit" class="btn btn-danger">Tolak</button>
                                        </div>
                                    </form>
                                </details>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="muted">Tidak ada permintaan menunggu persetujuan.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2>Riwayat</h2>

    <div style="overflow-x: auto;">
        <table>
            <thead>
                <tr>
                    <th>Status</th>
                    <th>KPI</th>
                    <th>Tahun</th>
                    <th>Oleh</th>
                    <th>Waktu (WITA)</th>
                    <th>Catatan</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($history as $mcr)
                    <tr>
                        <td>
                            @if ($mcr->status === 'approved')
                                <span class="badge badge-open">Disetujui</span>
                            @else
                                <span class="badge badge-archived">Ditolak</span>
                            @endif
                        </td>
                        <td>
                            @if ($mcr->type === 'year_copy')
                                Salin master {{ $mcr->payload['from'] ?? '-' }} → {{ $mcr->payload['to'] ?? '-' }}
                                @if (isset($mcr->payload['snapshot_id']))
                                    <div class="muted">snapshot #{{ $mcr->payload['snapshot_id'] }}</div>
                                @endif
                            @else
                                {{ $mcr->kpi?->plan_activity ?? '-' }}
                            @endif
                        </td>
                        <td>{{ $mcr->year?->year ?? '-' }}</td>
                        <td>{{ $mcr->reviewedBy?->username ?? '-' }}</td>
                        <td>{{ \App\Support\Waktu::wita($mcr->reviewed_at) }}</td>
                        <td>{{ $mcr->review_note ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="muted">Belum ada riwayat.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
