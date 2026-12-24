<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_open_matrix(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id, 'Day');
        $staff = $this->makeUser('staff');

        $this->actingAs($staff)
            ->get("/years/{$year->year}/matriks")
            ->assertOk()
            ->assertSee($kpi->plan_activity);
    }

    public function test_staff_saves_realisasi_and_it_logs_change(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id, 'Day');
        $staff = $this->makeUser('staff');

        $this->actingAs($staff)
            ->put("/kpi/{$kpi->id}/bulan/3", ['realisasi' => '5'])
            ->assertRedirect("/years/{$year->year}/matriks");

        $value = KpiMonthValue::where('kpi_id', $kpi->id)->where('month', 3)->first();
        $this->assertNotNull($value);
        $this->assertEquals(5.0, (float) $value->realisasi);

        $logs = ChangeLog::where('kpi_id', $kpi->id)->where('field', 'realisasi')->get();
        $this->assertCount(1, $logs);
        $this->assertNull($logs->first()->old_value);
        $this->assertSame('5', $logs->first()->new_value);
        $this->assertSame($staff->id, $logs->first()->user_id);
        $this->assertSame(3, (int) $logs->first()->month);
    }

    public function test_day_satuan_rejects_text(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id, 'Day');
        $staff = $this->makeUser('staff');

        $this->actingAs($staff)
            ->putJson("/kpi/{$kpi->id}/bulan/3", ['realisasi' => 'na'])
            ->assertStatus(422);

        $this->assertSame(0, KpiMonthValue::where('kpi_id', $kpi->id)->count());
    }

    public function test_month_satuan_saves_realisasi_month(): void
    {
        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id, 'Month');
        $staff = $this->makeUser('staff');

        $this->actingAs($staff)
            ->put("/kpi/{$kpi->id}/bulan/3", ['realisasi_month' => '5'])
            ->assertRedirect("/years/{$year->year}/matriks");

        $value = KpiMonthValue::where('kpi_id', $kpi->id)->where('month', 3)->first();
        $this->assertNotNull($value);
        $this->assertSame(5, (int) $value->realisasi_month);
        $this->assertNull($value->realisasi);

        $log = ChangeLog::where('kpi_id', $kpi->id)->where('field', 'realisasi_month')->first();
        $this->assertNotNull($log);
        $this->assertSame('5', $log->new_value);
    }

    public function test_matrix_shows_score_column(): void
    {
        $year = $this->makeYear('open');

        $scoredKpi = $this->makeKpi($year->id, 'Month');
        KpiMonthValue::create(['kpi_id' => $scoredKpi->id, 'month' => 3, 'realisasi_month' => 3]);

        $emptyKpi = $this->makeKpi($year->id, 'Day');

        $staff = $this->makeUser('staff');

        $response = $this->actingAs($staff)
            ->get("/years/{$year->year}/matriks")
            ->assertOk()
            ->assertSee('>Score<', false)
            ->assertSee('105%')
            ->assertSee('class="muted">-</span>', false);

        $html = $response->getContent();
        $tgtPos = strpos($html, '<th class="tgt">');
        $scorePos = strpos($html, '<th class="score">');
        $monthPos = strpos($html, '<th class="m">');

        $this->assertTrue(
            $tgtPos !== false && $scorePos !== false && $monthPos !== false
            && $tgtPos < $scorePos && $scorePos < $monthPos,
            'Kolom Score harus berada di antara kolom Target dan kolom bulan Januari.'
        );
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

    private function makeKpi(int $yearId, string $satuan): Kpi
    {
        $category = KpiCategory::firstOrCreate(
            ['year_id' => $yearId, 'name' => 'Div Performance'],
            ['sort' => 1]
        );

        return Kpi::create([
            'year_id' => $yearId,
            'category_id' => $category->id,
            'sort' => 1,
            'plan_activity' => 'KPI Uji',
            'satuan' => $satuan,
            'indikator' => 'A(-)',
            'target_number' => $satuan === 'Month' ? null : 5,
            'target_month' => $satuan === 'Month' ? 3 : null,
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
