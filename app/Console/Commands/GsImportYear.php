<?php

namespace App\Console\Commands;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use App\Support\IndonesianMonth;
use App\Support\KpiValueParser;
use App\Support\YearImpact;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GsImportYear extends Command
{
    protected $signature = 'gs:import-year {year} {--file=} {--force} {--division=ACC_IT} {--confirm=} {--dry-run}';

    protected $description = 'Import KPI parameters for a given year from the extracted xlsb JSON.';

    private const MONTH_KEYS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    private const ANNUAL_CATEGORIES = ['Audit Rating', 'Cost Performance'];

    public function handle(): int
    {
        $yearNumber = (int) $this->argument('year');

        $path = $this->option('file') ?: database_path('data/kpi_'.$yearNumber.'.json');

        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        $rows = json_decode(file_get_contents($path), true);

        if (! is_array($rows)) {
            $this->error('Invalid JSON payload.');

            return self::FAILURE;
        }

        $division = Division::where('code', $this->option('division'))->first();

        $yearQuery = AppraisalYear::where('year', $yearNumber);

        if ($division) {
            $yearQuery->where('division_id', $division->id);
        }

        $year = $yearQuery->first();

        if (! $year) {
            $this->error("Tahun {$yearNumber} belum ada di appraisal_years. Jalankan gs:copy-year terlebih dahulu.");

            return self::FAILURE;
        }

        $filledCount = $this->countFilledMonths($year->id);
        $hasChangeLogs = ChangeLog::where('year_id', $year->id)->exists()
            || ChangeLog::whereIn('kpi_id', Kpi::where('year_id', $year->id)->pluck('id'))->exists();

        if (($filledCount > 0 || $hasChangeLogs) && ! $this->option('force')) {
            $this->error("Tahun {$yearNumber} sudah memiliki data: {$filledCount} sel terisi".($hasChangeLogs ? ' dan memiliki riwayat perubahan (change_logs).' : '.').' Gunakan --force untuk menimpa.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->printImpact($division, $year, $yearNumber);

            return self::SUCCESS;
        }

        if ($this->option('force') && $this->yearHasData($division, $year)) {
            $confirm = (string) $this->option('confirm');

            if ($confirm !== (string) $yearNumber) {
                $this->error("Operasi destruktif: wajib sertakan --confirm={$yearNumber}.");
                $this->printImpact($division, $year, $yearNumber);

                return self::FAILURE;
            }
        }

        DB::transaction(function () use ($year, $rows, $yearNumber) {
            $kpiIds = Kpi::where('year_id', $year->id)->pluck('id');

            KpiMonthValue::whereIn('kpi_id', $kpiIds)->delete();
            Kpi::where('year_id', $year->id)->delete();
            KpiCategory::where('year_id', $year->id)->delete();

            $categorySort = 0;
            $categoryModels = [];
            $realisasiKey = 'realisasi_'.$yearNumber;

            foreach ($rows as $row) {
                $categoryName = (string) ($row['category'] ?? '');

                if (! isset($categoryModels[$categoryName])) {
                    $categorySort++;
                    $categoryModels[$categoryName] = KpiCategory::create([
                        'year_id' => $year->id,
                        'name' => $categoryName,
                        'sort' => $categorySort,
                    ]);
                }

                $category = $categoryModels[$categoryName];

                $target = KpiValueParser::parseTarget($row['target'] ?? null);

                $kpi = Kpi::create([
                    'year_id' => $year->id,
                    'category_id' => $category->id,
                    'sort' => $this->nextSortInCategory($category, $year->id),
                    'plan_activity' => (string) ($row['plan_activity'] ?? ''),
                    'satuan' => (string) ($row['satuan'] ?? ''),
                    'indikator' => (string) ($row['indikator'] ?? ''),
                    'target_number' => $target['target_number'],
                    'target_month' => $target['target_month'],
                    'annual_realisasi' => $this->parseAnnualRealisasi($row[$realisasiKey] ?? null),
                    'is_annual' => in_array($categoryName, self::ANNUAL_CATEGORIES, true),
                    'is_active' => true,
                ]);

                $months = $row['months'] ?? [];

                foreach (self::MONTH_KEYS as $monthKey) {
                    $month = IndonesianMonth::shortKeyToNumber($monthKey);
                    $cell = $months[$monthKey] ?? [];

                    $parsed = KpiValueParser::parseRealisasi($cell['realisasi'] ?? '');

                    KpiMonthValue::create([
                        'kpi_id' => $kpi->id,
                        'month' => $month,
                        'realisasi' => $parsed['realisasi'],
                        'realisasi_month' => $parsed['realisasi_month'],
                        'raw_value' => $parsed['raw_value'],
                        'remarks' => $this->emptyToNull($cell['remarks'] ?? ''),
                        'legacy_evidence_text' => $this->emptyToNull($cell['evidence'] ?? ''),
                        'updated_at' => null,
                    ]);
                }
            }
        });

        $this->printSummary($yearNumber);

        return self::SUCCESS;
    }

    private function parseAnnualRealisasi(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = trim((string) $value);

        if ($text === '' || ! is_numeric($text)) {
            return null;
        }

        return (float) $text;
    }

    private function nextSortInCategory(KpiCategory $category, int $yearId): int
    {
        return Kpi::where('year_id', $yearId)
            ->where('category_id', $category->id)
            ->max('sort') + 1;
    }

    private function emptyToNull(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function countFilledMonths(int $yearId): int
    {
        return KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $yearId))
            ->where(function ($q) {
                $q->whereNotNull('realisasi')
                    ->orWhereNotNull('realisasi_month')
                    ->orWhereNotNull('raw_value')
                    ->orWhereNotNull('legacy_evidence_text')
                    ->orWhereNotNull('remarks');
            })
            ->count();
    }

    private function yearHasData(?Division $division, AppraisalYear $year): bool
    {
        if ($division !== null) {
            return YearImpact::hasData($division, $year->year);
        }

        return $this->countFilledMonths($year->id) > 0 || Kpi::where('year_id', $year->id)->exists();
    }

    private function printImpact(?Division $division, AppraisalYear $year, int $yearNumber): void
    {
        if ($division !== null) {
            $counts = YearImpact::counts($division, $yearNumber);
        } else {
            $kpiIds = Kpi::where('year_id', $year->id)->pluck('id');
            $counts = [
                'kpis' => Kpi::where('year_id', $year->id)->count(),
                'kategori' => KpiCategory::where('year_id', $year->id)->count(),
                'nilai' => KpiMonthValue::whereIn('kpi_id', $kpiIds)->count(),
                'bukti' => 0,
                'riwayat' => ChangeLog::where('year_id', $year->id)->count(),
                'mcr' => 0,
            ];
        }

        $this->line("Akan MENGHAPUS data tahun {$yearNumber}: {$counts['kpis']} KPI, {$counts['kategori']} kategori, {$counts['nilai']} nilai bulan, {$counts['bukti']} bukti, {$counts['riwayat']} riwayat perubahan.");
    }

    private function printSummary(int $yearNumber): void
    {
        $year = AppraisalYear::where('year', $yearNumber)->first();

        if (! $year) {
            $this->warn("Tahun {$yearNumber} tidak ditemukan.");

            return;
        }

        $kpiCount = Kpi::where('year_id', $year->id)->count();
        $categoryCount = KpiCategory::where('year_id', $year->id)->count();
        $monthCount = KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))->count();
        $realisasiCount = $this->countFilledMonths($year->id);

        $this->info("Impor {$yearNumber} selesai.");
        $this->line("Kategori: {$categoryCount}");
        $this->line("KPI: {$kpiCount}");
        $this->line("Nilai bulan: {$monthCount}");
        $this->line("Realisasi terisi: {$realisasiCount}");
    }
}
