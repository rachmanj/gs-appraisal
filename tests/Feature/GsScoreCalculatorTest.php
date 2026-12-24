<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use App\Services\KpiScoreCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsScoreCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private KpiScoreCalculator $calculator;

    private ?AppraisalYear $testYear = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new KpiScoreCalculator;
        $this->testYear = null;
    }

    public function test_2025_golden_scores(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $year = AppraisalYear::where('year', 2025)->firstOrFail();

        $kpis = $year->kpis()->where('is_active', true)->with('monthValues')->orderBy('sort')->get();

        $filled = $kpis
            ->map(fn ($kpi) => $this->calculator->kpiScore($kpi))
            ->filter(fn ($score) => $score !== null)
            ->values();

        $this->assertCount(34, $filled);

        $result = $this->calculator->yearResult($year);

        $this->assertEqualsWithDelta(0.9929024064171124, $result['dept_score'], 1e-9);
        $this->assertNull($result['audit_score']);
        $this->assertNull($result['final']);
        $this->assertNull($result['rating']);
        $this->assertSame([
            'outstanding' => 21,
            'exceed' => 8,
            'meet_expectation' => 0,
            'need_improvement' => 0,
            'failed' => 5,
        ], $result['distribution']);
    }

    public function test_2026_golden_scores(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();
        $this->artisan('gs:import-year', [
            'year' => 2026,
            '--file' => database_path('data/kpi_2026_referensi.json'),
            '--force' => true,
            '--confirm' => 2026,
        ])->assertSuccessful();

        $year = AppraisalYear::where('year', 2026)->firstOrFail();

        $kpis = $year->kpis()
            ->where('is_active', true)
            ->with(['category', 'monthValues'])
            ->get()
            ->sortBy(fn (Kpi $kpi) => [$kpi->category->sort, $kpi->sort])
            ->values();

        $this->assertCount(62, $kpis);
        $this->assertSame(5, $year->categories()->count());

        $categoryCounts = $kpis
            ->groupBy(fn (Kpi $kpi) => $kpi->category->name)
            ->map(fn ($group) => $group->count())
            ->all();

        $this->assertSame([
            'Dept / Div Performance' => 26,
            'Project Support' => 25,
            'Compliance & Regulatory' => 7,
            'Audit Rating' => 1,
            'Cost Performance' => 3,
        ], $categoryCounts);

        $this->assertSame(4, $year->kpis()->where('is_annual', true)->count());

        $result = $this->calculator->yearResult($year);

        $this->assertEqualsWithDelta(1.0166856060606053, $result['dept_score'], 1e-9);
        $this->assertNull($result['audit_score']);
        $this->assertNull($result['final']);
        $this->assertNull($result['rating']);
        $this->assertSame([
            'outstanding' => 34,
            'exceed' => 8,
            'meet_expectation' => 3,
            'need_improvement' => 1,
            'failed' => 2,
        ], $result['distribution']);

        $fixture = json_decode(file_get_contents(database_path('data/kpi_2026_referensi.json')), true);

        $this->assertCount(62, $fixture);

        foreach ($kpis as $index => $kpi) {
            $row = $fixture[$index];

            $this->assertSame($row['plan_activity'], $kpi->plan_activity, "Urutan KPI $index tidak cocok.");

            $score = $this->calculator->kpiScore($kpi);

            if ($row['score'] === '0x2a') {
                // Baris Excel 21 (#N/A di workbook: daftar bulan pindah ke B102:B113,
                // tapi rumus G masih menunjuk $B$109:$B$120 yang basi). Aplikasi
                // menghitung benar: bulan November vs target Maret -> clamp 0.70.
                $this->assertEqualsWithDelta(0.70, $score, 1e-9, $kpi->plan_activity);
            } else {
                $expectedScore = ($row['score'] === '' || $row['score'] === null) ? null : (float) $row['score'];

                if ($expectedScore === null) {
                    $this->assertNull($score, "{$kpi->plan_activity}: skor diharapkan kosong, dapat ".var_export($score, true));
                } else {
                    $this->assertEqualsWithDelta($expectedScore, $score, 1e-9, $kpi->plan_activity);
                }
            }

            if (strtoupper(trim((string) $kpi->satuan)) === 'MONTH') {
                continue;
            }

            $expectedF = ($row['realisasi_2026'] === '' || $row['realisasi_2026'] === null)
                ? null
                : (float) $row['realisasi_2026'];
            $F = $this->calculator->annualRealization($kpi);

            if ($expectedF === null) {
                $this->assertNull($F, "{$kpi->plan_activity}: F diharapkan kosong, dapat ".var_export($F, true));
            } else {
                $this->assertEqualsWithDelta($expectedF, $F, 1e-9, $kpi->plan_activity);
            }
        }
    }

    public function test_row_26_uses_annual_realisasi_override(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $year = AppraisalYear::where('year', 2025)->firstOrFail();

        $kpi = $year->kpis()
            ->where('plan_activity', 'like', 'Harus dilaporkan%')
            ->firstOrFail();

        $this->assertEqualsWithDelta(100.0, $this->calculator->annualRealization($kpi), 1e-9);
        $this->assertEqualsWithDelta(1.02, $this->calculator->kpiScore($kpi), 1e-9);
    }

    public function test_row_64_npi_uses_annual_realisasi_override(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $year = AppraisalYear::where('year', 2025)->firstOrFail();

        $kpi = $year->kpis()
            ->where('plan_activity', 'NPI')
            ->firstOrFail();

        $this->assertEqualsWithDelta(1.0, $this->calculator->annualRealization($kpi), 1e-9);
        $this->assertEqualsWithDelta(1.018, $this->calculator->kpiScore($kpi), 1e-9);
    }

    public function test_annual_realisasi_overrides_monthly_and_falls_back_when_empty(): void
    {
        $kpi = $this->makeKpi(
            ['satuan' => '%', 'indikator' => 'A(-)', 'target_number' => 100, 'annual_realisasi' => 50],
            [1 => 10, 2 => 20]
        );

        $this->assertEqualsWithDelta(50.0, $this->calculator->annualRealization($kpi), 1e-9);

        $kpi->update(['annual_realisasi' => null]);
        $kpi = $kpi->fresh(['monthValues']);

        $this->assertEqualsWithDelta(15.0, $this->calculator->annualRealization($kpi), 1e-9);
    }

    public function test_copy_year_does_not_copy_annual_realisasi(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();

        $year = AppraisalYear::where('year', 2026)->firstOrFail();

        $this->assertSame(0, $year->kpis()->whereNotNull('annual_realisasi')->count());
    }

    public function test_month_kpis_with_march_target_score_1_05(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $year = AppraisalYear::where('year', 2025)->firstOrFail();

        foreach ([
            'Perpanjangan Licensi SAP B1',
            'Aplikasi Adikara MOCA',
            'Aplikasi Daily Production Report (DPR)',
        ] as $planActivity) {
            $kpi = Kpi::where('year_id', $year->id)->where('plan_activity', $planActivity)->first();

            $this->assertNotNull($kpi, "KPI tidak ditemukan: {$planActivity}");
            $this->assertEqualsWithDelta(1.05, $this->calculator->kpiScore($kpi), 1e-9, $planActivity);
        }
    }

    public function test_s_minus_target_greater_than_zero(): void
    {
        $kpi = $this->makeKpi(['satuan' => '%', 'indikator' => 'S(-)', 'target_number' => 100], [1 => 103]);

        $this->assertEqualsWithDelta(1.0, $this->calculator->kpiScore($kpi), 1e-9);
    }

    public function test_s_minus_target_zero_clamps_low(): void
    {
        $kpi = $this->makeKpi(['satuan' => '%', 'indikator' => 'S(-)', 'target_number' => 0], [1 => 5]);

        $this->assertEqualsWithDelta(0.70, $this->calculator->kpiScore($kpi), 1e-9);
    }

    public function test_s_minus_rp_satuan(): void
    {
        $kpi = $this->makeKpi(['satuan' => 'RP', 'indikator' => 'S(-)', 'target_number' => null], [1 => 10000000]);

        $this->assertEqualsWithDelta(1.04, $this->calculator->kpiScore($kpi), 1e-9);
    }

    public function test_plus_indicator_with_target_above_100(): void
    {
        $kpi = $this->makeKpi(['satuan' => '%', 'indikator' => 'S(+)', 'target_number' => 200], [1 => 195]);

        $this->assertEqualsWithDelta(0.80, $this->calculator->kpiScore($kpi), 1e-9);
    }

    public function test_plus_indicator_target_at_most_4_uses_0_4_over_e(): void
    {
        $kpi = $this->makeKpi(['satuan' => '%', 'indikator' => 'S(+)', 'target_number' => 2], [1 => 1]);

        $this->assertEqualsWithDelta(0.92, $this->calculator->kpiScore($kpi), 1e-9);
    }

    public function test_plus_indicator_target_at_most_100_uses_0_1(): void
    {
        $kpi = $this->makeKpi(['satuan' => '%', 'indikator' => 'S(+)', 'target_number' => 100], [1 => 98]);

        $this->assertEqualsWithDelta(0.92, $this->calculator->kpiScore($kpi), 1e-9);
    }

    public function test_minus_indicator_branch(): void
    {
        $kpi = $this->makeKpi(['satuan' => '%', 'indikator' => 'A(-)', 'target_number' => 10], [1 => 12]);

        $this->assertEqualsWithDelta(0.82, $this->calculator->kpiScore($kpi), 1e-9);
    }

    public function test_npi_plan_activity_branch(): void
    {
        $kpi = $this->makeKpi(
            ['satuan' => 'Indeks', 'indikator' => 'A', 'target_number' => 10, 'plan_activity' => 'NPI', 'annual_realisasi' => 12],
            []
        );

        $this->assertEqualsWithDelta(0.94, $this->calculator->kpiScore($kpi), 1e-9);
    }

    public function test_day_satuan_clamps_low_at_0_70(): void
    {
        $kpi = $this->makeKpi(['satuan' => 'Day', 'indikator' => 'A(-)', 'target_number' => 0], [1 => 12]);

        $this->assertEqualsWithDelta(0.70, $this->calculator->kpiScore($kpi), 1e-9);
    }

    public function test_annual_realization_average_for_a_indicators(): void
    {
        $kpi = $this->makeKpi(['satuan' => '%', 'indikator' => 'A(-)', 'target_number' => 10], [1 => 2, 2 => 4, 3 => 6]);

        $this->assertEqualsWithDelta(4.0, $this->calculator->annualRealization($kpi), 1e-9);

        $plus = $this->makeKpi(['satuan' => '%', 'indikator' => 'A(+)', 'target_number' => 10], [1 => 2, 2 => 4]);

        $this->assertEqualsWithDelta(3.0, $this->calculator->annualRealization($plus), 1e-9);
    }

    public function test_annual_realization_sum_for_s_indicators(): void
    {
        $kpi = $this->makeKpi(['satuan' => '%', 'indikator' => 'S(+)', 'target_number' => 10], [1 => 2, 2 => 4, 3 => 6]);

        $this->assertEqualsWithDelta(12.0, $this->calculator->annualRealization($kpi), 1e-9);
    }

    public function test_annual_realization_month_returns_first_filled_month(): void
    {
        $year = $this->makeYear();
        $category = $this->makeCategory($year->id);

        $kpi = Kpi::create([
            'year_id' => $year->id,
            'category_id' => $category->id,
            'sort' => 1,
            'plan_activity' => 'KPI Month',
            'satuan' => 'Month',
            'indikator' => 'A(-)',
            'target_number' => null,
            'target_month' => 3,
            'is_active' => true,
        ]);

        KpiMonthValue::create(['kpi_id' => $kpi->id, 'month' => 4, 'realisasi_month' => 4]);
        KpiMonthValue::create(['kpi_id' => $kpi->id, 'month' => 2, 'realisasi_month' => 2]);

        $this->assertSame(2, $this->calculator->annualRealization($kpi->fresh(['monthValues'])));
    }

    private function makeKpi(array $overrides = [], array $monthValues = []): Kpi
    {
        $year = $this->makeYear();
        $category = $this->makeCategory($year->id);

        $kpi = Kpi::create(array_merge([
            'year_id' => $year->id,
            'category_id' => $category->id,
            'sort' => 1,
            'plan_activity' => 'KPI Uji',
            'satuan' => null,
            'indikator' => null,
            'target_number' => null,
            'target_month' => null,
            'is_active' => true,
        ], $overrides));

        foreach ($monthValues as $month => $value) {
            KpiMonthValue::create([
                'kpi_id' => $kpi->id,
                'month' => $month,
                'realisasi' => $value,
            ]);
        }

        return $kpi->fresh(['monthValues']);
    }

    private function makeYear(): AppraisalYear
    {
        if ($this->testYear !== null) {
            return $this->testYear;
        }

        $division = Division::firstOrCreate(['code' => 'ACC_IT'], ['name' => 'ACCOUNTING & IT']);

        return $this->testYear = AppraisalYear::create([
            'division_id' => $division->id,
            'year' => 2026,
            'status' => 'open',
        ]);
    }

    private function makeCategory(int $yearId): KpiCategory
    {
        return KpiCategory::firstOrCreate(
            ['year_id' => $yearId, 'name' => 'Div Performance'],
            ['sort' => 1]
        );
    }
}
