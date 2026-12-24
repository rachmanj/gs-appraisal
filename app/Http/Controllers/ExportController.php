<?php

namespace App\Http\Controllers;

use App\Models\AppraisalYear;
use App\Services\KpiScoreCalculator;
use App\Support\DivisionScope;
use App\Support\IndonesianMonth;
use App\Support\NumberFormat;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

class ExportController extends Controller
{
    private const MONTH_NAMES = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    public function __construct(private KpiScoreCalculator $calculator) {}

    public function ekspor(Request $request, int $year): Response
    {
        $appraisalYear = DivisionScope::resolveYear($request, $year);

        $appraisalYear->load([
            'division',
            'categories' => fn ($q) => $q->orderBy('sort'),
            'categories.kpis' => fn ($q) => $q->where('is_active', true)->orderBy('sort'),
            'categories.kpis.monthValues',
        ]);

        $rows = $this->buildRows($appraisalYear);
        $result = $this->calculator->yearResult($appraisalYear);

        try {
            return $this->xlsx($appraisalYear, $rows, $result);
        } catch (Throwable $e) {
            report($e);

            return $this->csv($appraisalYear, $rows, $result);
        }
    }

    private function buildRows(AppraisalYear $appraisalYear): array
    {
        $rows = [];

        foreach ($appraisalYear->categories as $category) {
            foreach ($category->kpis as $kpi) {
                $months = $kpi->monthValues->keyBy('month');

                $monthCells = [];

                for ($month = 1; $month <= 12; $month++) {
                    $value = $months->get($month);
                    $monthCells[$month] = $this->formatMonthCell($kpi, $value);
                }

                $rows[] = [
                    'category' => $category->name,
                    'plan_activity' => $kpi->plan_activity,
                    'satuan' => $kpi->satuan,
                    'indikator' => $kpi->indikator,
                    'target' => $this->formatTarget($kpi),
                    'months' => $monthCells,
                    'f' => $this->formatF($kpi, $this->calculator->annualRealization($kpi)),
                    'g' => $this->formatG($this->calculator->kpiScore($kpi)),
                ];
            }
        }

        return $rows;
    }

    private function xlsx(AppraisalYear $appraisalYear, array $rows, array $result): Response
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setTitle('Appraisal '.$appraisalYear->year);

        $kpiSheet = $spreadsheet->getActiveSheet();
        $kpiSheet->setTitle('KPI');

        $headers = ['Kategori', 'Plan Activity', 'Satuan', 'Indikator', 'Target', ...self::MONTH_NAMES, 'F', 'G'];
        $kpiSheet->fromArray($headers, null, 'A1');

        $rowIndex = 2;

        foreach ($rows as $row) {
            $kpiSheet->fromArray([
                $row['category'],
                $row['plan_activity'],
                $row['satuan'],
                $row['indikator'],
                $row['target'],
                ...array_values($row['months']),
                $row['f'],
                $row['g'],
            ], null, 'A'.$rowIndex);
            $rowIndex++;
        }

        $this->styleHeaderRow($kpiSheet, count($headers));

        $resultSheet = $spreadsheet->createSheet();
        $resultSheet->setTitle('RESULT');

        $resultSheet->fromArray([
            ['Dept/Div Score', $result['dept_score'] !== null ? number_format($result['dept_score'], 4) : '-'],
            ['Audit Rating Score', $result['audit_score'] !== null ? number_format($result['audit_score'], 4) : '-'],
            ['Bobot', NumberFormat::trim((string) $appraisalYear->bobot_dept).' : '.NumberFormat::trim((string) $appraisalYear->bobot_audit)],
            ['Final Scored', $result['final'] !== null ? number_format($result['final'], 4) : '-'],
            ['Rating', $result['rating'] ?? '-'],
            [''],
            ['Distribusi', 'OUTSTANDING', 'EXCEED', 'MEET EXPECTATION', 'NEED IMPROVEMENT', 'FAILED'],
            ['Jumlah', $result['distribution']['outstanding'], $result['distribution']['exceed'], $result['distribution']['meet_expectation'], $result['distribution']['need_improvement'], $result['distribution']['failed']],
        ], null, 'A1');

        $writer = new Xlsx($spreadsheet);

        ob_start();
        $writer->save('php://output');
        $content = ob_get_clean();

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="appraisal_'.$appraisalYear->year.'.xlsx"',
        ]);
    }

    private function csv(AppraisalYear $appraisalYear, array $rows, array $result): Response
    {
        $stream = fopen('php://temp', 'r+');

        fwrite($stream, "\xEF\xBB\xBF");

        $headers = ['Kategori', 'Plan Activity', 'Satuan', 'Indikator', 'Target', ...self::MONTH_NAMES, 'F', 'G'];
        fputcsv($stream, $headers);

        foreach ($rows as $row) {
            fputcsv($stream, [
                $row['category'],
                $row['plan_activity'],
                $row['satuan'],
                $row['indikator'],
                $row['target'],
                ...array_values($row['months']),
                $row['f'],
                $row['g'],
            ]);
        }

        fputcsv($stream, []);
        fputcsv($stream, ['RESULT']);
        fputcsv($stream, ['Dept/Div Score', $result['dept_score'] !== null ? number_format($result['dept_score'], 4) : '-']);
        fputcsv($stream, ['Audit Rating Score', $result['audit_score'] !== null ? number_format($result['audit_score'], 4) : '-']);
        fputcsv($stream, ['Final Scored', $result['final'] !== null ? number_format($result['final'], 4) : '-']);
        fputcsv($stream, ['Rating', $result['rating'] ?? '-']);

        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="ekspor_'.$appraisalYear->year.'.csv"',
        ]);
    }

    private function formatTarget($kpi): string
    {
        if ($kpi->target_month !== null) {
            return IndonesianMonth::numberToName($kpi->target_month);
        }

        if ($kpi->target_number !== null) {
            return NumberFormat::trim((string) $kpi->target_number);
        }

        return '';
    }

    private function formatF($kpi, $realisasi): string
    {
        if ($realisasi === null) {
            return '';
        }

        if (strtoupper(trim((string) $kpi->satuan)) === 'MONTH') {
            return IndonesianMonth::numberToName((int) $realisasi);
        }

        return rtrim(rtrim(number_format((float) $realisasi, 4, '.', ''), '0'), '.');
    }

    private function formatG(?float $score): string
    {
        if ($score === null) {
            return '';
        }

        return rtrim(rtrim(number_format($score * 100, 2, '.', ''), '0'), '.').'%';
    }

    private function formatMonthCell($kpi, $value): string
    {
        if ($value === null) {
            return '';
        }

        if (strtoupper(trim((string) $kpi->satuan)) === 'MONTH') {
            if ($value->realisasi_month !== null) {
                return IndonesianMonth::numberToName((int) $value->realisasi_month);
            }

            return '';
        }

        if ($value->realisasi !== null) {
            return rtrim(rtrim(number_format((float) $value->realisasi, 4, '.', ''), '0'), '.');
        }

        return '';
    }

    private function styleHeaderRow($sheet, int $columnCount): void
    {
        $lastColumn = $this->columnLetter($columnCount);
        $style = $sheet->getStyle('A1:'.$lastColumn.'1');

        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFDDEBF7');
        $style->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    }

    private function columnLetter(int $index): string
    {
        $letters = '';

        while ($index > 0) {
            $index--;
            $letters = chr(65 + ($index % 26)).$letters;
            $index = intdiv($index, 26);
        }

        return $letters;
    }
}
