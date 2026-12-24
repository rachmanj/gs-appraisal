<?php

namespace App\Http\Controllers;

use App\Services\KpiScoreCalculator;
use App\Support\DivisionScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PrintController extends Controller
{
    public function __construct(private KpiScoreCalculator $calculator) {}

    public function cetak(Request $request, int $year): Response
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

        $pdf = Pdf::loadView('print.pdf', compact('appraisalYear', 'rows', 'result'))
            ->setPaper('a4', 'landscape');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="appraisal-'.$year.'.pdf"',
        ]);
    }
}
