<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use App\Models\User;
use App\Services\KpiScoreCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsAnnualKpiTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_2025_flags_audit_rating_and_cost_performance_as_annual(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $year = AppraisalYear::where('year', 2025)->firstOrFail();

        $annual = Kpi::where('year_id', $year->id)->where('is_annual', true)->get();

        $this->assertCount(4, $annual);

        $categoryNames = $annual->map(fn ($kpi) => $kpi->category->name)->unique()->sort()->values()->all();
        $this->assertSame(['Audit Rating', 'Cost Performance'], $categoryNames);

        $this->assertSame(52, Kpi::where('year_id', $year->id)->where('is_annual', false)->count());
    }

    public function test_copy_year_preserves_is_annual_flag(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();

        $year = AppraisalYear::where('year', 2026)->firstOrFail();

        $this->assertSame(4, Kpi::where('year_id', $year->id)->where('is_annual', true)->count());
        $this->assertSame(0, Kpi::where('year_id', $year->id)->whereNotNull('annual_realisasi')->count());
    }

    public function test_matrix_renders_annual_category_as_single_ytd_cell_and_normal_rows_as_12_cells(): void
    {
        $year = $this->makeYear('open');

        $auditCategory = KpiCategory::create(['year_id' => $year->id, 'name' => 'Audit Rating', 'sort' => 1]);
        $deptCategory = KpiCategory::create(['year_id' => $year->id, 'name' => 'Div Performance', 'sort' => 2]);

        $annualKpi = Kpi::create([
            'year_id' => $year->id,
            'category_id' => $auditCategory->id,
            'sort' => 1,
            'plan_activity' => 'Audit rating by IAS',
            'satuan' => 'skor',
            'indikator' => 'S(+)',
            'target_number' => 94,
            'annual_realisasi' => 95,
            'is_annual' => true,
            'is_active' => true,
        ]);

        $normalKpi = Kpi::create([
            'year_id' => $year->id,
            'category_id' => $deptCategory->id,
            'sort' => 1,
            'plan_activity' => 'KPI Bulanan',
            'satuan' => 'Day',
            'indikator' => 'A(-)',
            'target_number' => 0,
            'is_annual' => false,
            'is_active' => true,
        ]);

        $staff = $this->makeUser('staff');

        $response = $this->actingAs($staff)->get("/years/{$year->year}/matriks");

        $response->assertOk();
        $response->assertSee("/kpi/{$annualKpi->id}/tahunan", false);
        $response->assertSee('95', false);
        $response->assertSee("/kpi/{$normalKpi->id}/bulan/1", false);

        $html = $response->getContent();

        $start = strpos($html, 'id="mpanel-'.$auditCategory->id.'"');
        $end = strpos($html, 'id="mpanel-'.$deptCategory->id.'"');
        $panel = substr($html, $start, $end - $start);

        $this->assertStringContainsString('<th class="m ytd">YTD</th>', $panel);
        $this->assertStringNotContainsString('Januari', $panel);
        $this->assertStringNotContainsString('Desember', $panel);
        $this->assertSame(1, substr_count($panel, '<td class="m annual ytd">'));

        $this->assertSame(12, substr_count($html, '<td class="m">'));
    }

    public function test_annual_put_saves_value_and_logs_change(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeAnnualKpi($year->id);
        $staff = $this->makeUser('staff');

        $this->actingAs($staff)
            ->put("/kpi/{$kpi->id}/tahunan", ['realisasi' => '94'])
            ->assertRedirect("/years/{$year->year}/matriks");

        $kpi->refresh();

        $this->assertEqualsWithDelta(94.0, (float) $kpi->annual_realisasi, 1e-9);

        $log = ChangeLog::where('kpi_id', $kpi->id)->where('field', 'realisasi_tahunan')->first();

        $this->assertNotNull($log);
        $this->assertNull($log->month);
        $this->assertSame('94', $log->new_value);
        $this->assertSame($staff->id, $log->user_id);
    }

    public function test_annual_put_empty_value_clears_realisasi(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeAnnualKpi($year->id, 94);
        $staff = $this->makeUser('staff');

        $this->actingAs($staff)
            ->put("/kpi/{$kpi->id}/tahunan", ['realisasi' => ''])
            ->assertRedirect("/years/{$year->year}/matriks");

        $this->assertNull($kpi->fresh()->annual_realisasi);
    }

    public function test_annual_modal_fragment_returns_ok_without_html(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeAnnualKpi($year->id);
        $staff = $this->makeUser('staff');

        $response = $this->actingAs($staff)->get("/kpi/{$kpi->id}/tahunan?modal=1");

        $response->assertOk();
        $response->assertDontSee('<html', false);
        $response->assertSee('data-modal-title', false);
        $response->assertSee('name="realisasi"', false);
    }

    public function test_annual_put_rejected_for_archived_year(): void
    {
        $year = $this->makeYear('archived');
        $kpi = $this->makeAnnualKpi($year->id);
        $staff = $this->makeUser('staff');

        $this->actingAs($staff)
            ->put("/kpi/{$kpi->id}/tahunan", ['realisasi' => '94'])
            ->assertStatus(423);
    }

    public function test_annual_put_rejected_for_non_annual_kpi(): void
    {
        $year = $this->makeYear('open');
        $category = KpiCategory::create(['year_id' => $year->id, 'name' => 'Div Performance', 'sort' => 1]);
        $kpi = Kpi::create([
            'year_id' => $year->id,
            'category_id' => $category->id,
            'sort' => 1,
            'plan_activity' => 'KPI Bulanan',
            'satuan' => 'Day',
            'indikator' => 'A(-)',
            'target_number' => 0,
            'is_annual' => false,
            'is_active' => true,
        ]);
        $staff = $this->makeUser('staff');

        $this->actingAs($staff)
            ->put("/kpi/{$kpi->id}/tahunan", ['realisasi' => '94'])
            ->assertStatus(404);
    }

    public function test_monthly_put_rejected_for_annual_kpi(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeAnnualKpi($year->id);
        $staff = $this->makeUser('staff');

        $this->actingAs($staff)
            ->put("/kpi/{$kpi->id}/bulan/1", ['realisasi' => '5'])
            ->assertStatus(422);

        $this->assertSame(0, KpiMonthValue::where('kpi_id', $kpi->id)->count());
    }

    public function test_annual_kpi_uses_annual_realisasi_as_f(): void
    {
        $year = $this->makeYear('open');
        $category = KpiCategory::create(['year_id' => $year->id, 'name' => 'Cost Performance', 'sort' => 1]);
        $kpi = Kpi::create([
            'year_id' => $year->id,
            'category_id' => $category->id,
            'sort' => 1,
            'plan_activity' => 'BOTO',
            'satuan' => '%',
            'indikator' => 'A(-)',
            'target_number' => 100,
            'annual_realisasi' => 95,
            'is_annual' => true,
            'is_active' => true,
        ]);

        KpiMonthValue::create(['kpi_id' => $kpi->id, 'month' => 1, 'realisasi' => 10]);

        $calculator = new KpiScoreCalculator;

        $this->assertEqualsWithDelta(95.0, $calculator->annualRealization($kpi->fresh(['monthValues'])), 1e-9);
    }

    private function makeYear(string $status): AppraisalYear
    {
        $division = Division::firstOrCreate(['code' => 'ACC_IT'], ['name' => 'ACCOUNTING & IT']);

        return AppraisalYear::create([
            'division_id' => $division->id,
            'year' => 2026,
            'status' => $status,
        ]);
    }

    private function makeAnnualKpi(int $yearId, ?float $annualRealisasi = null): Kpi
    {
        $category = KpiCategory::firstOrCreate(
            ['year_id' => $yearId, 'name' => 'Audit Rating'],
            ['sort' => 1]
        );

        return Kpi::create([
            'year_id' => $yearId,
            'category_id' => $category->id,
            'sort' => 1,
            'plan_activity' => 'Audit rating by IAS',
            'satuan' => 'skor',
            'indikator' => 'S(+)',
            'target_number' => 94,
            'annual_realisasi' => $annualRealisasi,
            'is_annual' => true,
            'is_active' => true,
        ]);
    }

    private function makeUser(string $role, string $username = 'staff1'): User
    {
        $division = Division::firstOrCreate(['code' => 'ACC_IT'], ['name' => 'ACCOUNTING & IT']);

        return User::create([
            'name' => 'Staff Satu',
            'username' => $username,
            'email' => null,
            'role' => $role,
            'division_id' => $role === 'admin' ? null : $division->id,
            'password' => 'secret-123',
        ]);
    }
}
