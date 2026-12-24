<?php

namespace App\Console\Commands;

use App\Models\AppraisalYear;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use App\Support\IndonesianMonth;
use App\Support\KpiValueParser;
use App\Support\YearImpact;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GsImport2025 extends Command
{
    protected $signature = 'gs:import-2025 {--file=} {--fresh} {--confirm=} {--dry-run}';

    protected $description = 'Import KPI 2025 (ACCOUNTING & IT) from the extracted xlsb JSON.';

    private const MONTH_KEYS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    private const ANNUAL_CATEGORIES = ['Audit Rating', 'Cost Performance'];

    public function handle(): int
    {
        $path = $this->option('file') ?: database_path('data/kpi_2025.json');

        if (! is_file($path)) {
            $this->error("File not found: {$path}");

            return self::FAILURE;
        }

        $rows = json_decode(file_get_contents($path), true);

        if (! is_array($rows)) {
            $this->error('Invalid JSON payload.');

            return self::FAILURE;
        }

        $existing = AppraisalYear::where('year', 2025)->exists();

        if ($existing && ! $this->option('fresh')) {
            $this->info('Tahun 2025 sudah diimpor. Gunakan --fresh untuk mengimpor ulang.');

            return self::SUCCESS;
        }

        $division = Division::firstOrCreate(
            ['code' => 'ACC_IT'],
            ['name' => 'ACCOUNTING & IT'],
        );

        $hasKpi = Kpi::whereHas(
            'year',
            fn ($q) => $q->where('year', 2025)->where('division_id', $division->id)
        )->exists();

        if ($this->option('dry-run')) {
            $counts = YearImpact::counts($division, 2025);
            $this->line("Akan MENGHAPUS data tahun 2025: {$counts['kpis']} KPI, {$counts['kategori']} kategori, {$counts['nilai']} nilai bulan, {$counts['bukti']} bukti, {$counts['riwayat']} riwayat perubahan.");

            return self::SUCCESS;
        }

        if ($this->option('fresh') && $hasKpi) {
            $confirm = (string) $this->option('confirm');

            if ($confirm !== '2025') {
                $this->error('Operasi destruktif: wajib sertakan --confirm=2025.');
                $counts = YearImpact::counts($division, 2025);
                $this->line("Akan MENGHAPUS data tahun 2025: {$counts['kpis']} KPI, {$counts['kategori']} kategori, {$counts['nilai']} nilai bulan, {$counts['bukti']} bukti, {$counts['riwayat']} riwayat perubahan.");

                return self::FAILURE;
            }
        }

        DB::transaction(function () use ($rows) {
            if ($this->option('fresh')) {
                AppraisalYear::where('year', 2025)->delete();
            }

            $division = Division::firstOrCreate(
                ['code' => 'ACC_IT'],
                ['name' => 'ACCOUNTING & IT'],
            );

            $year = AppraisalYear::create([
                'division_id' => $division->id,
                'year' => 2025,
                'status' => 'archived',
                'manager_name' => 'RACHMAN YULIKISWANTO',
                'finance_director_name' => 'M. REZA',
                'operation_director_name' => 'AGUS TRIYANTO',
                'gm_operation_name' => 'ACHMAD FAONIZAN',
                'archived_at' => now(),
            ]);

            $categorySort = 0;
            $categoryModels = [];

            foreach ($rows as $index => $row) {
                $categoryName = $row['category'];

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
                    'annual_realisasi' => $this->parseAnnualRealisasi($row['realisasi_2025'] ?? null),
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

        $this->printSummary();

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

    private function printSummary(): void
    {
        $year = AppraisalYear::where('year', 2025)->first();

        if (! $year) {
            $this->warn('Tahun 2025 tidak ditemukan.');

            return;
        }

        $kpiCount = Kpi::where('year_id', $year->id)->count();
        $categoryCount = KpiCategory::where('year_id', $year->id)->count();
        $monthCount = KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))->count();
        $realisasiCount = KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))
            ->where(function ($q) {
                $q->whereNotNull('realisasi')
                    ->orWhereNotNull('realisasi_month')
                    ->orWhereNotNull('raw_value');
            })
            ->count();
        $evidenceCount = KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))
            ->whereNotNull('legacy_evidence_text')
            ->count();
        $remarksCount = KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))
            ->whereNotNull('remarks')
            ->count();

        $this->info('Impor 2025 selesai.');
        $this->line("Kategori: {$categoryCount}");
        $this->line("KPI: {$kpiCount}");
        $this->line("Nilai bulan: {$monthCount}");
        $this->line("Realisasi terisi: {$realisasiCount}");
        $this->line("Evidence (legacy): {$evidenceCount}");
        $this->line("Remarks: {$remarksCount}");
    }
}
