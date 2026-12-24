<?php

namespace App\Http\Controllers;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Services\KpiScoreCalculator;
use App\Support\DivisionScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SummaryController extends Controller
{
    public function __construct(private KpiScoreCalculator $calculator) {}

    public function show(Request $request, int $year): View
    {
        $appraisalYear = DivisionScope::resolveYear($request, $year);

        $appraisalYear->load([
            'division',
            'categories' => fn ($q) => $q->orderBy('sort'),
            'categories.kpis' => fn ($q) => $q->where('is_active', true)->orderBy('sort'),
            'categories.kpis.monthValues',
        ]);

        $rows = [];

        foreach ($appraisalYear->categories as $category) {
            foreach ($category->kpis as $kpi) {
                $rows[] = [
                    'category' => $category->name,
                    'kpi' => $kpi,
                    'realisasi' => $this->calculator->annualRealization($kpi),
                    'score' => $this->calculator->kpiScore($kpi),
                ];
            }
        }

        $result = $this->calculator->yearResult($appraisalYear);

        return view('summary.show', compact('appraisalYear', 'rows', 'result'));
    }

    public function storeSignatories(Request $request, int $year): RedirectResponse
    {
        $appraisalYear = DivisionScope::resolveYear($request, $year);

        abort_if($appraisalYear->isArchived(), 423);

        $data = $request->validate([
            'manager_name' => ['nullable', 'string', 'max:255'],
            'gm_operation_name' => ['nullable', 'string', 'max:255'],
            'finance_director_name' => ['nullable', 'string', 'max:255'],
            'operation_director_name' => ['nullable', 'string', 'max:255'],
            'manager_signed_date' => ['nullable', 'date'],
            'gm_operation_signed_date' => ['nullable', 'date'],
            'finance_director_signed_date' => ['nullable', 'date'],
            'operation_director_signed_date' => ['nullable', 'date'],
        ]);

        $old = $this->signatorySnapshot($appraisalYear);

        $updates = [];

        foreach ([
            'manager_name',
            'gm_operation_name',
            'finance_director_name',
            'operation_director_name',
        ] as $key) {
            if (array_key_exists($key, $data)) {
                $updates[$key] = $data[$key];
            }
        }

        foreach ([
            'manager_signed_date',
            'gm_operation_signed_date',
            'finance_director_signed_date',
            'operation_director_signed_date',
        ] as $key) {
            if (array_key_exists($key, $data)) {
                $updates[$key] = $this->optionalDate($data[$key]);
            }
        }

        if ($updates !== []) {
            $appraisalYear->update($updates);
        }

        ChangeLog::create([
            'year_id' => $appraisalYear->id,
            'field' => 'signatory',
            'old_value' => json_encode($old),
            'new_value' => json_encode($this->signatorySnapshot($appraisalYear->fresh())),
            'user_id' => $request->user()->id,
            'created_at' => now(),
        ]);

        return redirect()->route('summary.show', $appraisalYear->year)
            ->with('status', 'Blok tanda tangan berhasil disimpan.');
    }

    private function optionalDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }

    private function signatorySnapshot(AppraisalYear $year): array
    {
        return [
            'manager_name' => $year->manager_name,
            'gm_operation_name' => $year->gm_operation_name,
            'finance_director_name' => $year->finance_director_name,
            'operation_director_name' => $year->operation_director_name,
            'manager_signed_date' => $year->manager_signed_date?->format('Y-m-d'),
            'gm_operation_signed_date' => $year->gm_operation_signed_date?->format('Y-m-d'),
            'finance_director_signed_date' => $year->finance_director_signed_date?->format('Y-m-d'),
            'operation_director_signed_date' => $year->operation_director_signed_date?->format('Y-m-d'),
        ];
    }
}
