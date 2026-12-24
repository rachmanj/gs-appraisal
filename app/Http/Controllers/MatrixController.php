<?php

namespace App\Http\Controllers;

use App\Models\ChangeLog;
use App\Models\EvidenceFile;
use App\Models\Kpi;
use App\Models\KpiMonthValue;
use App\Services\KpiScoreCalculator;
use App\Support\DivisionScope;
use App\Support\NumberFormat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MatrixController extends Controller
{
    public function __construct(private KpiScoreCalculator $calculator) {}

    public function show(Request $request, int $year): View
    {
        $appraisalYear = DivisionScope::resolveYear($request, $year);

        $appraisalYear->load([
            'division',
            'categories' => fn ($q) => $q->orderBy('sort'),
            'categories.kpis' => fn ($q) => $q->orderBy('sort'),
            'categories.kpis.monthValues',
        ]);

        $kpiIds = $appraisalYear->categories
            ->flatMap(fn ($category) => $category->kpis->pluck('id'))
            ->all();

        $valuesByKpi = KpiMonthValue::whereIn('kpi_id', $kpiIds)
            ->get()
            ->groupBy('kpi_id')
            ->map(fn ($group) => $group->keyBy('month'));

        $evidenceByKpi = EvidenceFile::whereNull('deleted_at')
            ->whereIn('kpi_id', $kpiIds)
            ->get()
            ->groupBy('kpi_id')
            ->map(fn ($group) => $group->groupBy('month')->map->count());

        $scoresByKpi = [];

        foreach ($appraisalYear->categories as $category) {
            foreach ($category->kpis as $kpi) {
                $scoresByKpi[$kpi->id] = $this->calculator->kpiScore($kpi);
            }
        }

        return view('matrix.index', compact('appraisalYear', 'valuesByKpi', 'evidenceByKpi', 'scoresByKpi'));
    }

    public function edit(Request $request, Kpi $kpi, int $month): View
    {
        DivisionScope::authorizeKpi($request->user(), $kpi);

        abort_if($month < 1 || $month > 12, 404);
        abort_if($kpi->is_annual, 404);

        $year = $kpi->year;

        $value = KpiMonthValue::where('kpi_id', $kpi->id)->where('month', $month)->first();

        $evidenceFiles = EvidenceFile::where('kpi_id', $kpi->id)
            ->where('month', $month)
            ->whereNull('deleted_at')
            ->with('uploadedBy')
            ->orderBy('uploaded_at')
            ->get();

        $history = ChangeLog::where('kpi_id', $kpi->id)
            ->with('user')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $data = compact('kpi', 'year', 'month', 'value', 'evidenceFiles', 'history');

        if ($request->boolean('modal') || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return view('matrix._cell_body', array_merge($data, ['modal' => true]));
        }

        return view('matrix.cell', $data);
    }

    public function evidence(Request $request, Kpi $kpi, int $month): View
    {
        DivisionScope::authorizeKpi($request->user(), $kpi);

        abort_if($month < 1 || $month > 12, 404);
        abort_if($kpi->is_annual, 404);

        $year = $kpi->year;

        $evidenceFiles = EvidenceFile::where('kpi_id', $kpi->id)
            ->where('month', $month)
            ->whereNull('deleted_at')
            ->with('uploadedBy')
            ->orderBy('uploaded_at')
            ->get();

        $data = compact('kpi', 'year', 'month', 'evidenceFiles');

        if ($request->boolean('modal') || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return view('matrix._evidence_body', array_merge($data, ['modal' => true]));
        }

        return view('matrix.evidence', $data);
    }

    public function update(Request $request, Kpi $kpi, int $month): RedirectResponse
    {
        DivisionScope::authorizeKpi($request->user(), $kpi);

        abort_if($month < 1 || $month > 12, 404);
        abort_if($kpi->is_annual, 422);

        $year = $kpi->year;

        abort_if($year->isArchived(), 423);

        $isMonth = strtoupper(trim((string) $kpi->satuan)) === 'MONTH';

        $rules = ['remarks' => ['nullable', 'string']];

        if ($isMonth) {
            $rules['realisasi_month'] = ['nullable', 'integer', 'min:1', 'max:12'];
        } else {
            $rules['realisasi'] = ['nullable', 'numeric'];
        }

        $data = $request->validate($rules);

        $existing = KpiMonthValue::where('kpi_id', $kpi->id)->where('month', $month)->first();

        if ($isMonth) {
            $newRealisasi = null;
            $newRealisasiMonth = $this->optionalInt($data['realisasi_month'] ?? null);
        } else {
            $newRealisasi = $this->optionalFloat($data['realisasi'] ?? null);
            $newRealisasiMonth = null;
        }

        $newRemarks = $this->optionalString($data['remarks'] ?? null);

        KpiMonthValue::updateOrCreate(
            ['kpi_id' => $kpi->id, 'month' => $month],
            [
                'realisasi' => $newRealisasi,
                'realisasi_month' => $newRealisasiMonth,
                'remarks' => $newRemarks,
                'updated_by' => $request->user()->id,
                'updated_at' => now(),
            ]
        );

        $this->logValueChanges($year->id, $kpi, $month, $existing, $isMonth, $newRealisasi, $newRealisasiMonth, $newRemarks, $request->user()->id);

        return redirect()
            ->route('matrix.index', $year->year)
            ->with('status', 'Realisasi KPI bulan '.$month.' disimpan.');
    }

    public function editAnnual(Request $request, Kpi $kpi): View
    {
        DivisionScope::authorizeKpi($request->user(), $kpi);

        abort_unless($kpi->is_annual, 404);

        $year = $kpi->year;

        $history = ChangeLog::where('kpi_id', $kpi->id)
            ->with('user')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        $data = compact('kpi', 'year', 'history');

        if ($request->boolean('modal') || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return view('matrix._annual_body', array_merge($data, ['modal' => true]));
        }

        return view('matrix.annual', $data);
    }

    public function updateAnnual(Request $request, Kpi $kpi): RedirectResponse
    {
        DivisionScope::authorizeKpi($request->user(), $kpi);

        abort_unless($kpi->is_annual, 404);

        $year = $kpi->year;

        abort_if($year->isArchived(), 423);

        $data = $request->validate([
            'realisasi' => ['nullable', 'numeric'],
        ]);

        $newRealisasi = $this->optionalFloat($data['realisasi'] ?? null);
        $oldRealisasi = $kpi->annual_realisasi;

        $kpi->update(['annual_realisasi' => $newRealisasi]);

        $oldFloat = $oldRealisasi !== null ? (float) $oldRealisasi : null;

        if ($oldFloat !== $newRealisasi) {
            ChangeLog::create([
                'year_id' => $year->id,
                'kpi_id' => $kpi->id,
                'month' => null,
                'field' => 'realisasi_tahunan',
                'old_value' => $oldRealisasi !== null ? NumberFormat::trim((string) $oldRealisasi) : null,
                'new_value' => $newRealisasi !== null ? NumberFormat::trim((string) $newRealisasi) : null,
                'user_id' => $request->user()->id,
                'created_at' => now(),
            ]);
        }

        return redirect()
            ->route('matrix.index', $year->year)
            ->with('status', 'Realisasi tahunan KPI disimpan.');
    }

    private function logValueChanges(
        int $yearId,
        Kpi $kpi,
        int $month,
        ?KpiMonthValue $existing,
        bool $isMonth,
        ?float $newRealisasi,
        ?int $newRealisasiMonth,
        ?string $newRemarks,
        int $userId
    ): void {
        $now = now();

        if ($isMonth) {
            $oldMonth = $existing?->realisasi_month;
            $oldMonthInt = $oldMonth !== null ? (int) $oldMonth : null;

            if ($oldMonthInt !== $newRealisasiMonth) {
                ChangeLog::create([
                    'year_id' => $yearId,
                    'kpi_id' => $kpi->id,
                    'month' => $month,
                    'field' => 'realisasi_month',
                    'old_value' => $oldMonthInt !== null ? (string) $oldMonthInt : null,
                    'new_value' => $newRealisasiMonth !== null ? (string) $newRealisasiMonth : null,
                    'user_id' => $userId,
                    'created_at' => $now,
                ]);
            }
        } else {
            $oldRealisasi = $existing?->realisasi;
            $oldFloat = $oldRealisasi !== null ? (float) $oldRealisasi : null;

            if ($oldFloat !== $newRealisasi) {
                ChangeLog::create([
                    'year_id' => $yearId,
                    'kpi_id' => $kpi->id,
                    'month' => $month,
                    'field' => 'realisasi',
                    'old_value' => $oldRealisasi !== null ? NumberFormat::trim((string) $oldRealisasi) : null,
                    'new_value' => $newRealisasi !== null ? NumberFormat::trim((string) $newRealisasi) : null,
                    'user_id' => $userId,
                    'created_at' => $now,
                ]);
            }
        }

        $oldRemarks = $existing?->remarks;

        if ($oldRemarks !== $newRemarks) {
            ChangeLog::create([
                'year_id' => $yearId,
                'kpi_id' => $kpi->id,
                'month' => $month,
                'field' => 'remarks',
                'old_value' => $oldRemarks,
                'new_value' => $newRemarks,
                'user_id' => $userId,
                'created_at' => $now,
            ]);
        }
    }

    private function optionalInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function optionalFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }

    private function optionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
