<?php

namespace App\Http\Controllers;

use App\Models\ChangeLog;
use App\Models\Kpi;
use App\Models\MasterChangeRequest;
use App\Models\User;
use App\Support\DivisionScope;
use App\Support\KpiValueParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    public function createRequest(Request $request, int $year, int $kpi): View
    {
        $user = $request->user();
        abort_unless($user->isSubmitter() || $user->isAdmin(), 403);

        $appraisalYear = DivisionScope::resolveYear($request, $year);
        DivisionScope::authorizeYear($user, $appraisalYear);
        abort_if($appraisalYear->isArchived(), 403);

        $kpiModel = Kpi::where('year_id', $appraisalYear->id)->findOrFail($kpi);

        return view('approvals.request', [
            'appraisalYear' => $appraisalYear,
            'kpi' => $kpiModel,
        ]);
    }

    public function storeRequest(Request $request, int $year, int $kpi): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isSubmitter() || $user->isAdmin(), 403);

        $appraisalYear = DivisionScope::resolveYear($request, $year);
        DivisionScope::authorizeYear($user, $appraisalYear);
        abort_if($appraisalYear->isArchived(), 403);

        $kpiModel = Kpi::where('year_id', $appraisalYear->id)->findOrFail($kpi);

        $data = $request->validate([
            'plan_activity' => ['nullable', 'string'],
            'satuan' => ['nullable', 'string', 'max:50'],
            'indikator' => ['nullable', 'string', 'max:50'],
            'target' => ['nullable', 'string', 'max:50'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $target = KpiValueParser::parseTarget($data['target'] ?? null);

        $before = $this->masterSnapshot($kpiModel);

        $after = [
            'plan_activity' => $data['plan_activity'] ?? null,
            'satuan' => $data['satuan'] ?? null,
            'indikator' => $data['indikator'] ?? null,
            'target_number' => $target['target_number'],
            'target_month' => $target['target_month'],
            'sort' => isset($data['sort']) ? (int) $data['sort'] : $kpiModel->sort,
        ];

        if ($before === $after) {
            return back()
                ->withInput()
                ->withErrors(['reason' => 'Tidak ada perubahan untuk diajukan.']);
        }

        MasterChangeRequest::create([
            'division_id' => $appraisalYear->division_id,
            'year_id' => $appraisalYear->id,
            'kpi_id' => $kpiModel->id,
            'type' => 'kpi_update',
            'payload' => ['before' => $before, 'after' => $after],
            'reason' => $data['reason'],
            'status' => 'pending',
            'requested_by' => $user->id,
        ]);

        return redirect()->route('years.show', DivisionScope::yearUrlParams($request, $appraisalYear))
            ->with('status', 'Permintaan perubahan terkirim dan menunggu persetujuan direktur.');
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isDirector() || $user->isAdmin(), 403);

        $query = MasterChangeRequest::query()
            ->with(['year', 'kpi', 'requestedBy', 'reviewedBy']);

        if ($user->isDirector()) {
            $query->where('division_id', $user->division_id);
        }

        $pending = (clone $query)
            ->where('status', 'pending')
            ->orderByDesc('created_at')
            ->get();

        $history = (clone $query)
            ->whereIn('status', ['approved', 'rejected'])
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return view('approvals.index', compact('pending', 'history'));
    }

    public function approve(Request $request, MasterChangeRequest $masterChangeRequest): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeReviewer($user, $masterChangeRequest);

        if ($masterChangeRequest->status !== 'pending') {
            return redirect()->route('approval.index')
                ->withErrors(['request' => 'Permintaan sudah diproses.']);
        }

        DB::transaction(function () use ($masterChangeRequest, $user) {
            $mcr = MasterChangeRequest::whereKey($masterChangeRequest->id)->lockForUpdate()->first();

            if (! $mcr || $mcr->status !== 'pending') {
                return;
            }

            $kpi = $mcr->kpi;

            if ($kpi === null) {
                return;
            }

            $before = $this->masterSnapshot($kpi);
            $after = $mcr->payload['after'] ?? [];

            $kpi->update([
                'plan_activity' => $after['plan_activity'] ?? $kpi->plan_activity,
                'satuan' => $after['satuan'] ?? null,
                'indikator' => $after['indikator'] ?? null,
                'target_number' => $after['target_number'] ?? null,
                'target_month' => $after['target_month'] ?? null,
                'sort' => $after['sort'] ?? $kpi->sort,
            ]);

            ChangeLog::create([
                'year_id' => $mcr->year_id,
                'kpi_id' => $kpi->id,
                'month' => null,
                'field' => 'master',
                'old_value' => json_encode($before),
                'new_value' => json_encode($this->masterSnapshot($kpi->fresh())),
                'user_id' => $user->id,
                'created_at' => now(),
            ]);

            $mcr->update([
                'status' => 'approved',
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'applied_at' => now(),
            ]);
        });

        return redirect()->route('approval.index')
            ->with('status', 'Permintaan perubahan disetujui dan diterapkan.');
    }

    public function reject(Request $request, MasterChangeRequest $masterChangeRequest): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeReviewer($user, $masterChangeRequest);

        $data = $request->validate([
            'review_note' => ['required', 'string', 'min:3', 'max:2000'],
        ], [
            'review_note.required' => 'Alasan penolakan wajib diisi.',
        ]);

        if ($masterChangeRequest->status !== 'pending') {
            return redirect()->route('approval.index')
                ->withErrors(['request' => 'Permintaan sudah diproses.']);
        }

        $masterChangeRequest->update([
            'status' => 'rejected',
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'review_note' => $data['review_note'],
        ]);

        return redirect()->route('approval.index')
            ->with('status', 'Permintaan perubahan ditolak.');
    }

    private function authorizeReviewer(User $user, MasterChangeRequest $mcr): void
    {
        if ($user->isAdmin()) {
            return;
        }

        abort_unless(
            $user->isDirector() && $user->division_id !== null && (int) $user->division_id === (int) $mcr->division_id,
            403,
        );
    }

    private function masterSnapshot(Kpi $kpi): array
    {
        return [
            'plan_activity' => $kpi->plan_activity,
            'satuan' => $kpi->satuan,
            'indikator' => $kpi->indikator,
            'target_number' => $kpi->target_number !== null ? (float) $kpi->target_number : null,
            'target_month' => $kpi->target_month,
            'sort' => $kpi->sort,
        ];
    }
}
