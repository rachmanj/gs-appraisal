<?php

namespace App\Http\Controllers;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Kpi;
use App\Support\DivisionScope;
use App\Support\KpiValueParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class YearController extends Controller
{
    public function show(Request $request, int $year): View
    {
        $appraisalYear = DivisionScope::resolveYear($request, $year);

        abort_unless($request->user()->isAdmin() || $request->user()->isSubmitter(), 403);

        $appraisalYear->load(['division', 'categories' => fn ($q) => $q->orderBy('sort'), 'categories.kpis' => fn ($q) => $q->orderBy('sort')]);

        return view('years.show', compact('appraisalYear'));
    }

    public function edit(Request $request, int $year, int $kpi): View
    {
        $appraisalYear = DivisionScope::resolveYear($request, $year);
        $kpi = Kpi::where('year_id', $appraisalYear->id)->findOrFail($kpi);

        abort_if($appraisalYear->isArchived(), 403);

        $categories = $appraisalYear->categories()->orderBy('sort')->get();

        return view('years.edit', compact('appraisalYear', 'kpi', 'categories'));
    }

    public function update(Request $request, int $year, int $kpi): RedirectResponse
    {
        $appraisalYear = DivisionScope::resolveYear($request, $year);
        $kpiModel = Kpi::where('year_id', $appraisalYear->id)->findOrFail($kpi);

        abort_if($appraisalYear->isArchived(), 403);

        $data = $request->validate([
            'plan_activity' => ['required', 'string'],
            'satuan' => ['nullable', 'string', 'max:50'],
            'indikator' => ['nullable', 'string', 'max:50'],
            'target' => ['nullable', 'string', 'max:50'],
            'sort' => ['nullable', 'integer', 'min:0'],
        ]);

        $target = KpiValueParser::parseTarget($data['target'] ?? null);

        $old = $this->masterSnapshot($kpiModel);

        $kpiModel->update([
            'plan_activity' => $data['plan_activity'],
            'satuan' => $data['satuan'] ?? null,
            'indikator' => $data['indikator'] ?? null,
            'target_number' => $target['target_number'],
            'target_month' => $target['target_month'],
            'sort' => $data['sort'] ?? $kpiModel->sort,
        ]);

        ChangeLog::create([
            'year_id' => $appraisalYear->id,
            'kpi_id' => $kpiModel->id,
            'field' => 'master',
            'old_value' => json_encode($old),
            'new_value' => json_encode($this->masterSnapshot($kpiModel->fresh())),
            'user_id' => $request->user()->id,
            'created_at' => now(),
        ]);

        return redirect()->route('years.show', $appraisalYear->year)
            ->with('status', 'KPI berhasil diperbarui.');
    }

    public function openArchive(Request $request, int $year): RedirectResponse
    {
        $appraisalYear = DivisionScope::resolveYear($request, $year);
        $oldStatus = $appraisalYear->status;

        $appraisalYear->update([
            'status' => 'open',
            'archived_at' => null,
            'archived_by' => null,
        ]);

        $this->logYearStatusChange($appraisalYear, $oldStatus, 'open', $request->user()->id);

        return redirect()->route('years.show', $appraisalYear->year)
            ->with('status', 'Arsip tahun '.$appraisalYear->year.' dibuka.');
    }

    public function closeArchive(Request $request, int $year): RedirectResponse
    {
        $appraisalYear = DivisionScope::resolveYear($request, $year);
        $oldStatus = $appraisalYear->status;

        $appraisalYear->update([
            'status' => 'archived',
            'archived_at' => now(),
            'archived_by' => $request->user()->id,
        ]);

        $this->logYearStatusChange($appraisalYear, $oldStatus, 'archived', $request->user()->id);

        return redirect()->route('years.show', $appraisalYear->year)
            ->with('status', 'Tahun '.$appraisalYear->year.' diarsipkan.');
    }

    private function logYearStatusChange(AppraisalYear $appraisalYear, string $oldStatus, string $newStatus, int $userId): void
    {
        ChangeLog::create([
            'year_id' => $appraisalYear->id,
            'field' => 'year',
            'old_value' => $oldStatus,
            'new_value' => $newStatus,
            'user_id' => $userId,
            'created_at' => now(),
        ]);
    }

    private function masterSnapshot(Kpi $kpi): array
    {
        return [
            'plan_activity' => $kpi->plan_activity,
            'satuan' => $kpi->satuan,
            'indikator' => $kpi->indikator,
            'target_number' => $kpi->target_number,
            'target_month' => $kpi->target_month,
            'sort' => $kpi->sort,
        ];
    }
}
