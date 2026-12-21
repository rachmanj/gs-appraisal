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

        $this->artisan('gs:import-year', ['year' => 2026, '--file' => $file, '--force' => true])->assertSuccessful();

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
