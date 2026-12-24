<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsDivisionScopeTest extends TestCase
{
    use RefreshDatabase;

    private Division $divisionA;

    private Division $divisionB;

    private AppraisalYear $yearB;

    private Kpi $kpiA;

    private Kpi $kpiB;

    private User $staffA;

    private User $staffB;

    private User $admin;

    private User $nodiv;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();

        $this->divisionA = Division::where('code', 'ACC_IT')->firstOrFail();
        $this->divisionB = Division::create(['code' => 'DIV_B', 'name' => 'Divisi B']);

        $yearA = AppraisalYear::where('year', 2026)->where('division_id', $this->divisionA->id)->firstOrFail();

        $this->yearB = AppraisalYear::create([
            'division_id' => $this->divisionB->id,
            'year' => 2027,
            'status' => 'open',
        ]);

        $catA = KpiCategory::create(['year_id' => $yearA->id, 'name' => 'Div Performance', 'sort' => 1]);
        $this->kpiA = Kpi::create([
            'year_id' => $yearA->id,
            'category_id' => $catA->id,
            'sort' => 1,
            'plan_activity' => 'KPI A',
            'satuan' => 'Day',
            'indikator' => 'A(-)',
            'target_number' => 5,
            'is_active' => true,
        ]);

        $catB = KpiCategory::create(['year_id' => $this->yearB->id, 'name' => 'Div Performance', 'sort' => 1]);
        $this->kpiB = Kpi::create([
            'year_id' => $this->yearB->id,
            'category_id' => $catB->id,
            'sort' => 1,
            'plan_activity' => 'KPI B',
            'satuan' => 'Day',
            'indikator' => 'A(-)',
            'target_number' => 5,
            'is_active' => true,
        ]);

        $this->staffA = User::create([
            'name' => 'Staff A',
            'username' => 'staff_a',
            'email' => null,
            'role' => 'staff',
            'division_id' => $this->divisionA->id,
            'password' => 'secret-123',
        ]);

        $this->staffB = User::create([
            'name' => 'Staff B',
            'username' => 'staff_b',
            'email' => null,
            'role' => 'staff',
            'division_id' => $this->divisionB->id,
            'password' => 'secret-123',
        ]);

        $this->admin = User::create([
            'name' => 'Admin',
            'username' => 'admin',
            'email' => null,
            'role' => 'admin',
            'division_id' => null,
            'password' => 'secret-123',
        ]);

        $this->nodiv = User::create([
            'name' => 'Tanpa Divisi',
            'username' => 'nodiv',
            'email' => null,
            'role' => 'staff',
            'division_id' => null,
            'password' => 'secret-123',
        ]);
    }

    public function test_staff_a_sees_own_matrix_but_not_other_division(): void
    {
        $this->actingAs($this->staffA)
            ->get('/years/2026/matriks')
            ->assertOk();

        $this->actingAs($this->staffA)
            ->get('/years/2027/matriks')
            ->assertForbidden();

        $this->actingAs($this->staffA)
            ->put("/kpi/{$this->kpiB->id}/bulan/1", ['realisasi' => '5'])
            ->assertForbidden();

        $this->assertSame(0, KpiMonthValue::where('kpi_id', $this->kpiB->id)->count());
    }

    public function test_staff_a_saves_realisasi_on_own_kpi_and_logs_change(): void
    {
        $this->actingAs($this->staffA)
            ->put("/kpi/{$this->kpiA->id}/bulan/1", ['realisasi' => '5'])
            ->assertRedirect('/years/2026/matriks');

        $value = KpiMonthValue::where('kpi_id', $this->kpiA->id)->where('month', 1)->first();
        $this->assertNotNull($value);
        $this->assertEquals(5.0, (float) $value->realisasi);

        $logs = ChangeLog::where('kpi_id', $this->kpiA->id)->where('field', 'realisasi')->get();
        $this->assertCount(1, $logs);
        $this->assertSame($this->staffA->id, $logs->first()->user_id);
    }

    public function test_staff_without_division_sees_warning_and_gets_forbidden(): void
    {
        $this->actingAs($this->nodiv)
            ->get('/')
            ->assertOk()
            ->assertSee('belum dihubungkan ke divisi');

        $this->actingAs($this->nodiv)
            ->get('/years/2026/matriks')
            ->assertForbidden();
    }

    public function test_admin_sees_all_divisions_and_can_scope_by_division(): void
    {
        $this->actingAs($this->admin)
            ->get('/')
            ->assertOk()
            ->assertSee($this->divisionA->name)
            ->assertSee('Divisi B');

        $this->actingAs($this->admin)
            ->get('/years/2027/matriks?division='.$this->divisionB->id)
            ->assertOk()
            ->assertSee('KPI B');

        $this->actingAs($this->admin)
            ->get('/years/9999/matriks')
            ->assertNotFound();
    }

    public function test_duplicate_division_year_throws_query_exception(): void
    {
        $this->expectException(QueryException::class);

        AppraisalYear::create([
            'division_id' => $this->divisionA->id,
            'year' => 2026,
            'status' => 'open',
        ]);
    }

    public function test_admin_resolve_year_without_division_picks_smallest_division_id(): void
    {
        AppraisalYear::create([
            'division_id' => $this->divisionA->id,
            'year' => 2027,
            'status' => 'open',
        ]);

        $response = $this->actingAs($this->admin)
            ->get('/years/2027/matriks');

        $response->assertOk();
        $response->assertSee($this->divisionA->name);
        $response->assertDontSee($this->divisionB->name);
    }

    public function test_staff_still_forbidden_from_master_pages(): void
    {
        $this->actingAs($this->staffA)
            ->get('/years/2026')
            ->assertForbidden();

        $this->actingAs($this->staffA)
            ->get('/years/2026/kpi/'.$this->kpiA->id.'/edit')
            ->assertForbidden();
    }
}
