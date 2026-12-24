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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GsTeamTest extends TestCase
{
    use RefreshDatabase;

    private Division $divisionA;

    private Division $divisionB;

    private Kpi $kpiA;

    private User $manager;

    private User $staffA;

    private User $staffB;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.hero.base_url' => 'https://hero.test',
            'services.hero.api_key' => 'test-key',
        ]);

        Cache::flush();

        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();

        $this->divisionA = Division::where('code', 'ACC_IT')->firstOrFail();
        $this->divisionA->update(['hero_departments' => ['Accounting', 'Information Technology']]);

        $this->divisionB = Division::create([
            'code' => 'DIV_B',
            'name' => 'Divisi B',
            'hero_departments' => ['Production'],
        ]);

        $yearA = AppraisalYear::where('year', 2026)->where('division_id', $this->divisionA->id)->firstOrFail();

        AppraisalYear::create([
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

        $this->manager = User::create([
            'name' => 'Manager A',
            'username' => 'manager_a',
            'email' => null,
            'role' => 'manager',
            'division_id' => $this->divisionA->id,
            'password' => 'secret-123',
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
    }

    public function test_manager_sees_only_own_division_members_and_other_roles_are_forbidden(): void
    {
        $this->fakeHero();

        $submitter = User::create([
            'name' => 'Submitter',
            'username' => 'submitter1',
            'email' => null,
            'role' => 'submitter',
            'division_id' => $this->divisionA->id,
            'password' => 'secret-123',
        ]);

        $director = User::create([
            'name' => 'Director',
            'username' => 'director1',
            'email' => null,
            'role' => 'director',
            'division_id' => $this->divisionA->id,
            'password' => 'secret-123',
        ]);

        $this->actingAs($this->manager)
            ->get('/tim')
            ->assertOk()
            ->assertSee('Staff A')
            ->assertDontSee('Staff B');

        $this->actingAs($this->staffA)->get('/tim')->assertForbidden();
        $this->actingAs($submitter)->get('/tim')->assertForbidden();
        $this->actingAs($director)->get('/tim')->assertForbidden();
    }

    public function test_select_lists_only_eligible_candidates(): void
    {
        $this->fakeHero();

        User::create([
            'name' => 'Budi Dua',
            'username' => 'A2',
            'nik' => 'A2',
            'email' => 'A2@arka.local',
            'role' => 'staff',
            'division_id' => $this->divisionA->id,
            'password' => 'A2',
        ]);

        $this->actingAs($this->manager)
            ->get('/tim')
            ->assertOk()
            ->assertSee('Alice Satu — A1 — Accounting / Accountant')
            ->assertDontSee('Budi Dua — A2')
            ->assertDontSee('Chandra Tiga — A3')
            ->assertDontSee('Dewi Empat — A4');
    }

    public function test_manager_can_add_member_from_hero(): void
    {
        $this->fakeHero();

        $this->actingAs($this->manager)
            ->post('/tim/anggota', ['nik' => 'A1'])
            ->assertRedirect(route('team.index'));

        $user = User::where('nik', 'A1')->first();

        $this->assertNotNull($user);
        $this->assertSame('staff', $user->role);
        $this->assertSame($this->divisionA->id, (int) $user->division_id);
        $this->assertSame('A1', $user->username);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('A1', $user->password));

        $this->actingAs($this->manager)
            ->get('/tim')
            ->assertOk()
            ->assertSee('Alice Satu');
    }

    public function test_duplicate_nik_is_rejected(): void
    {
        $this->fakeHero();

        $this->actingAs($this->manager)
            ->post('/tim/anggota', ['nik' => 'A1'])
            ->assertRedirect(route('team.index'));

        $this->assertSame(1, User::where('nik', 'A1')->count());

        $this->actingAs($this->manager)
            ->from('/tim')
            ->post('/tim/anggota', ['nik' => 'A1'])
            ->assertSessionHasErrors('nik');

        $this->assertSame(1, User::where('nik', 'A1')->count());
    }

    public function test_nik_from_other_department_is_rejected(): void
    {
        $this->fakeHero();

        $this->actingAs($this->manager)
            ->from('/tim')
            ->post('/tim/anggota', ['nik' => 'A3'])
            ->assertSessionHasErrors('nik');

        $this->assertNull(User::where('nik', 'A3')->first());
    }

    public function test_new_staff_can_fill_kpi_but_not_other_division(): void
    {
        $this->fakeHero();

        $this->actingAs($this->manager)->post('/tim/anggota', ['nik' => 'A1']);

        $staff = User::where('nik', 'A1')->firstOrFail();

        $this->actingAs($staff)
            ->put("/kpi/{$this->kpiA->id}/bulan/1", ['realisasi' => '5'])
            ->assertRedirect('/years/2026/matriks');

        $value = KpiMonthValue::where('kpi_id', $this->kpiA->id)->where('month', 1)->first();
        $this->assertNotNull($value);
        $this->assertEquals(5.0, (float) $value->realisasi);

        $this->assertSame(1, ChangeLog::where('kpi_id', $this->kpiA->id)->where('field', 'realisasi')->count());

        $this->actingAs($staff)->get('/years/2027/matriks')->assertForbidden();
    }

    public function test_deactivated_member_cannot_login_until_reactivated(): void
    {
        $this->fakeHero();

        $member = User::create([
            'name' => 'Alice Satu',
            'username' => 'A1',
            'nik' => 'A1',
            'email' => 'A1@arka.local',
            'role' => 'staff',
            'division_id' => $this->divisionA->id,
            'password' => 'A1',
            'is_active' => true,
        ]);

        $this->actingAs($this->manager)
            ->post("/tim/anggota/{$member->id}/nonaktifkan")
            ->assertRedirect(route('team.index'));

        $this->app['auth']->forgetGuards();

        $this->post('/login', ['username' => 'A1', 'password' => 'A1']);
        $this->assertGuest();

        $this->actingAs($this->manager)
            ->post("/tim/anggota/{$member->id}/aktifkan")
            ->assertRedirect(route('team.index'));

        $this->app['auth']->forgetGuards();

        $this->post('/login', ['username' => 'A1', 'password' => 'A1']);
        $this->assertAuthenticated();
    }

    public function test_team_page_handles_hero_failure_gracefully(): void
    {
        Cache::flush();

        Http::fake([
            '*/api/employees' => Http::response('err', 500),
        ]);

        $this->actingAs($this->manager)
            ->get('/tim')
            ->assertOk()
            ->assertSee('tidak dapat dimuat');
    }

    private function fakeHero(): void
    {
        Http::fake([
            'https://hero.test/api/employees' => Http::response($this->heroEmployees(), 200),
        ]);
    }

    private function heroEmployees(): array
    {
        return [
            'data' => [
                [
                    'nik' => 'A1',
                    'employee' => ['fullname' => 'Alice Satu'],
                    'position' => [
                        'position_name' => 'Accountant',
                        'department' => ['department_name' => 'Accounting'],
                    ],
                    'project' => ['project_code' => 'PRJ-A'],
                    'is_active' => true,
                ],
                [
                    'nik' => 'A2',
                    'employee' => ['fullname' => 'Budi Dua'],
                    'position' => [
                        'position_name' => 'Developer',
                        'department' => ['department_name' => 'Information Technology'],
                    ],
                    'project' => ['project_code' => 'PRJ-B'],
                    'is_active' => true,
                ],
                [
                    'nik' => 'A3',
                    'employee' => ['fullname' => 'Chandra Tiga'],
                    'position' => [
                        'position_name' => 'Operator',
                        'department' => ['department_name' => 'Production'],
                    ],
                    'project' => ['project_code' => 'PRJ-C'],
                    'is_active' => true,
                ],
                [
                    'nik' => 'A4',
                    'employee' => ['fullname' => 'Dewi Empat'],
                    'position' => [
                        'position_name' => 'Accountant',
                        'department' => ['department_name' => 'Accounting'],
                    ],
                    'project' => ['project_code' => 'PRJ-D'],
                    'is_active' => false,
                ],
            ],
        ];
    }
}
