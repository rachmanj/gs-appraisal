<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsImportYearTest extends TestCase
{
    use RefreshDatabase;

    private const MONTH_KEYS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** @var string[] */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        $this->tempFiles = [];

        parent::tearDown();
    }

    public function test_import_year_populates_categories_kpis_and_empty_month_values(): void
    {
        $year = $this->makeYear();

        $rows = [
            $this->makeRow('Dept / Div Performance', 'KPI A', 0),
            $this->makeRow('Dept / Div Performance', 'KPI B', 100),
            $this->makeRow('Project Support', 'KPI C', 'Maret'),
        ];

        $this->artisan('gs:import-year', [
            'year' => 2026,
            '--file' => $this->writeJson($rows),
        ])->assertSuccessful();

        $year->refresh();

        $this->assertSame(2, KpiCategory::where('year_id', $year->id)->count());
        $this->assertSame(3, Kpi::where('year_id', $year->id)->count());
        $this->assertSame(36, KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))->count());

        $this->assertSame(0, KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))
            ->where(function ($q) {
                $q->whereNotNull('realisasi')
                    ->orWhereNotNull('realisasi_month')
                    ->orWhereNotNull('raw_value')
                    ->orWhereNotNull('remarks')
                    ->orWhereNotNull('legacy_evidence_text');
            })
            ->count());

        $monthKpi = Kpi::where('year_id', $year->id)->where('plan_activity', 'KPI C')->first();

        $this->assertNotNull($monthKpi);
        $this->assertSame(3, $monthKpi->target_month);
        $this->assertNull($monthKpi->target_number);
        $this->assertNull($monthKpi->annual_realisasi);

        $this->assertSame('RACHMAN YULIKISWANTO', $year->manager_name);
        $this->assertSame('M. REZA', $year->finance_director_name);
        $this->assertSame('AGUS TRIYANTO', $year->operation_director_name);
        $this->assertSame('ACHMAD FAONIZAN', $year->gm_operation_name);
        $this->assertSame('open', $year->status);
    }

    public function test_guard_blocks_when_data_exists_and_force_overwrites(): void
    {
        $year = $this->makeYear();

        $rows = [
            $this->makeRow('Dept / Div Performance', 'KPI A', 0),
            $this->makeRow('Dept / Div Performance', 'KPI B', 100),
            $this->makeRow('Project Support', 'KPI C', 'Maret'),
        ];

        $file = $this->writeJson($rows);

        $this->artisan('gs:import-year', ['year' => 2026, '--file' => $file])->assertSuccessful();

        $cell = KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))->first();
        $cell->update(['realisasi' => 12.5]);

        $this->assertNotNull(KpiMonthValue::where('id', $cell->id)->whereNotNull('realisasi')->first());

        $this->artisan('gs:import-year', ['year' => 2026, '--file' => $file])->assertFailed();

        $this->assertNotNull(KpiMonthValue::where('id', $cell->id)->whereNotNull('realisasi')->first());
        $this->assertSame(3, Kpi::where('year_id', $year->id)->count());
        $this->assertSame(36, KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))->count());

        $this->artisan('gs:import-year', ['year' => 2026, '--file' => $file, '--force' => true, '--confirm' => 2026])->assertSuccessful();

        $this->assertSame(3, Kpi::where('year_id', $year->id)->count());
        $this->assertSame(36, KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))->count());
        $this->assertSame(0, KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))
            ->where(function ($q) {
                $q->whereNotNull('realisasi')
                    ->orWhereNotNull('realisasi_month')
                    ->orWhereNotNull('raw_value')
                    ->orWhereNotNull('remarks')
                    ->orWhereNotNull('legacy_evidence_text');
            })
            ->count());
    }

    public function test_import_fails_when_year_does_not_exist(): void
    {
        $rows = [
            $this->makeRow('Dept / Div Performance', 'KPI A', 0),
        ];

        $this->artisan('gs:import-year', [
            'year' => 2026,
            '--file' => $this->writeJson($rows),
        ])
            ->expectsOutputToContain('belum ada')
            ->assertFailed();
    }

    public function test_import_fails_when_file_missing(): void
    {
        $this->makeYear();

        $this->artisan('gs:import-year', [
            'year' => 2026,
            '--file' => '/nonexistent/kpi_2026.json',
        ])->assertFailed();
    }

    public function test_2026_default_file_locks_parameters(): void
    {
        $this->makeYear();

        $this->artisan('gs:import-year', ['year' => 2026, '--force' => true])->assertSuccessful();

        $year = AppraisalYear::where('year', 2026)->firstOrFail();

        $kpis = $year->kpis()
            ->where('is_active', true)
            ->with('category')
            ->get()
            ->sortBy(fn (Kpi $kpi) => [$kpi->category->sort, $kpi->sort])
            ->values();

        $this->assertCount(62, $kpis);
        $this->assertSame(5, KpiCategory::where('year_id', $year->id)->count());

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

        $this->assertSame(0, $year->kpis()->whereNotNull('annual_realisasi')->count());

        $monthValues = KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))->get();

        $this->assertSame(744, $monthValues->count());
        $this->assertSame(219, $monthValues->whereNotNull('realisasi')->count());
        $this->assertSame(15, $monthValues->whereNotNull('realisasi_month')->count());
        $this->assertSame(278, $monthValues->whereNotNull('legacy_evidence_text')->count());
        $this->assertSame(10, $monthValues->whereNotNull('remarks')->count());

        $annualKpis = $year->kpis()->where('is_annual', true)->with('category')->get();

        $this->assertSame(4, $annualKpis->count());

        foreach ($annualKpis as $kpi) {
            $this->assertContains($kpi->category->name, ['Audit Rating', 'Cost Performance']);
        }
    }

    public function test_import_stores_na_cells_as_null_without_touching_other_cells(): void
    {
        $year = $this->makeYear();

        $months = [];
        foreach (self::MONTH_KEYS as $key) {
            $months[$key] = ['realisasi' => '', 'evidence' => '', 'remarks' => ''];
        }
        $months['Jan']['realisasi'] = 'na';
        $months['Feb']['realisasi'] = 'NA';
        $months['Mar']['evidence'] = 'evidence Maret';
        $months['Apr']['remarks'] = 'catatan April';

        $rows = [
            [
                'excel_row' => 10,
                'category' => 'Dept / Div Performance',
                'plan_activity' => 'KPI A',
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target' => 0,
                'realisasi_2026' => '',
                'score' => '',
                'months' => $months,
            ],
        ];

        $this->artisan('gs:import-year', [
            'year' => 2026,
            '--file' => $this->writeJson($rows),
        ])->assertSuccessful();

        $kpi = Kpi::where('year_id', $year->id)->where('plan_activity', 'KPI A')->firstOrFail();

        $jan = KpiMonthValue::where('kpi_id', $kpi->id)->where('month', 1)->firstOrFail();
        $this->assertNull($jan->realisasi);
        $this->assertNull($jan->realisasi_month);
        $this->assertNull($jan->raw_value);

        $feb = KpiMonthValue::where('kpi_id', $kpi->id)->where('month', 2)->firstOrFail();
        $this->assertNull($feb->realisasi);
        $this->assertNull($feb->realisasi_month);
        $this->assertNull($feb->raw_value);

        $mar = KpiMonthValue::where('kpi_id', $kpi->id)->where('month', 3)->firstOrFail();
        $this->assertSame('evidence Maret', $mar->legacy_evidence_text);

        $apr = KpiMonthValue::where('kpi_id', $kpi->id)->where('month', 4)->firstOrFail();
        $this->assertSame('catatan April', $apr->remarks);
    }

    private function makeYear(): AppraisalYear
    {
        $division = Division::create([
            'code' => 'ACC_IT',
            'name' => 'ACCOUNTING & IT',
        ]);

        return AppraisalYear::create([
            'division_id' => $division->id,
            'year' => 2026,
            'status' => 'open',
            'manager_name' => 'RACHMAN YULIKISWANTO',
            'finance_director_name' => 'M. REZA',
            'operation_director_name' => 'AGUS TRIYANTO',
            'gm_operation_name' => 'ACHMAD FAONIZAN',
        ]);
    }

    private function makeRow(string $category, string $planActivity, mixed $target): array
    {
        $months = [];

        foreach (self::MONTH_KEYS as $key) {
            $months[$key] = [
                'realisasi' => '',
                'evidence' => '',
                'remarks' => '',
            ];
        }

        return [
            'excel_row' => 10,
            'category' => $category,
            'plan_activity' => $planActivity,
            'satuan' => 'Day',
            'indikator' => 'A(-)',
            'target' => $target,
            'realisasi_2026' => '',
            'score' => '',
            'months' => $months,
        ];
    }

    private function writeJson(array $rows): string
    {
        $file = tempnam(sys_get_temp_dir(), 'kpi_import_');

        file_put_contents($file, json_encode($rows));

        $this->tempFiles[] = $file;

        return $file;
    }
}
