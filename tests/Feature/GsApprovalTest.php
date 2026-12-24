<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\MasterChangeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Division $divisionA;

    private Division $divisionB;

    private AppraisalYear $year2026;

    private AppraisalYear $year2027;

    private Kpi $kpi2026;

    private Kpi $kpi2027;

    private Kpi $kpi2025;

    private User $submitter;

    private User $director;

    private User $directorB;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();

        $this->divisionA = Division::where('code', 'ACC_IT')->firstOrFail();
        $this->divisionB = Division::create(['code' => 'DIV_B', 'name' => 'Divisi B']);

        $this->year2026 = AppraisalYear::where('year', 2026)
            ->where('division_id', $this->divisionA->id)
            ->firstOrFail();

        $this->year2027 = AppraisalYear::create([
            'division_id' => $this->divisionB->id,
            'year' => 2027,
            'status' => 'open',
        ]);

        $cat2026 = KpiCategory::create(['year_id' => $this->year2026->id, 'name' => 'Div Performance', 'sort' => 1]);
        $this->kpi2026 = Kpi::create([
            'year_id' => $this->year2026->id,
            'category_id' => $cat2026->id,
            'sort' => 1,
            'plan_activity' => 'KPI Utama',
            'satuan' => 'Day',
            'indikator' => 'A(-)',
            'target_number' => 5,
            'is_active' => true,
        ]);

        $cat2027 = KpiCategory::create(['year_id' => $this->year2027->id, 'name' => 'Div Performance', 'sort' => 1]);
        $this->kpi2027 = Kpi::create([
            'year_id' => $this->year2027->id,
            'category_id' => $cat2027->id,
            'sort' => 1,
            'plan_activity' => 'KPI Divisi B',
            'satuan' => 'Day',
            'indikator' => 'A(-)',
            'target_number' => 5,
            'is_active' => true,
        ]);

        $this->kpi2025 = Kpi::whereHas(
            'year',
            fn ($q) => $q->where('year', 2025)->where('division_id', $this->divisionA->id)
        )->firstOrFail();

        $this->submitter = $this->makeUser('submitter', $this->divisionA->id);
        $this->director = $this->makeUser('director', $this->divisionA->id);
        $this->directorB = $this->makeUser('director', $this->divisionB->id);
        $this->staff = $this->makeUser('staff', $this->divisionA->id);

        $this->admin = User::create([
            'name' => 'Admin',
            'username' => 'admin',
            'email' => null,
            'role' => 'admin',
            'division_id' => null,
            'password' => 'secret-123',
        ]);
    }

    public function test_submitter_sees_master_staff_forbidden_and_submitter_cannot_edit(): void
    {
        $this->actingAs($this->submitter)
            ->get('/years/2026')
            ->assertOk()
            ->assertSee('Ajukan perubahan');

        $this->actingAs($this->staff)
            ->get('/years/2026')
            ->assertForbidden();

        $this->actingAs($this->submitter)
            ->put('/years/2026/kpi/'.$this->kpi2026->id, [
                'plan_activity' => 'Berubah',
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target' => '9',
                'sort' => 1,
            ])
            ->assertForbidden();

        $this->assertSame('KPI Utama', $this->kpi2026->fresh()->plan_activity);
        $this->assertEquals(5.0, (float) $this->kpi2026->fresh()->target_number);
    }

    public function test_submitter_submits_request_without_changing_kpi(): void
    {
        $this->actingAs($this->submitter)
            ->post('/years/2026/kpi/'.$this->kpi2026->id.'/ajukan', [
                'plan_activity' => 'KPI Utama',
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target' => '7',
                'sort' => 1,
                'reason' => 'Naikkan target karena ada revisi.',
            ])
            ->assertRedirect('/years/2026');

        $mcr = MasterChangeRequest::where('kpi_id', $this->kpi2026->id)->first();

        $this->assertNotNull($mcr);
        $this->assertSame('pending', $mcr->status);
        $this->assertSame('kpi_update', $mcr->type);
        $this->assertSame($this->submitter->id, $mcr->requested_by);

        $this->assertEquals(5.0, (float) $this->kpi2026->fresh()->target_number);

        $this->actingAs($this->submitter)
            ->get('/years/2026')
            ->assertOk()
            ->assertSee('KPI Utama');
    }

    public function test_only_director_or_admin_can_view_approval_page(): void
    {
        $this->actingAs($this->submitter)
            ->post('/years/2026/kpi/'.$this->kpi2026->id.'/ajukan', [
                'plan_activity' => 'KPI Utama',
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target' => '7',
                'sort' => 1,
                'reason' => 'Naikkan target.',
            ])
            ->assertRedirect('/years/2026');

        $this->actingAs($this->director)
            ->get('/persetujuan')
            ->assertOk()
            ->assertSee('KPI Utama');

        $this->actingAs($this->staff)
            ->get('/persetujuan')
            ->assertForbidden();

        $this->actingAs($this->submitter)
            ->get('/persetujuan')
            ->assertForbidden();
    }

    public function test_director_approves_and_applies_master_change(): void
    {
        $this->actingAs($this->submitter)
            ->post('/years/2026/kpi/'.$this->kpi2026->id.'/ajukan', [
                'plan_activity' => 'KPI Utama',
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target' => '7',
                'sort' => 1,
                'reason' => 'Naikkan target.',
            ]);

        $mcr = MasterChangeRequest::first();

        $this->actingAs($this->director)
            ->post('/persetujuan/'.$mcr->id.'/setujui')
            ->assertRedirect('/persetujuan');

        $kpi = $this->kpi2026->fresh();
        $this->assertEquals(7.0, (float) $kpi->target_number);

        $mcr->refresh();
        $this->assertSame('approved', $mcr->status);
        $this->assertSame($this->director->id, $mcr->reviewed_by);
        $this->assertNotNull($mcr->reviewed_at);
        $this->assertNotNull($mcr->applied_at);

        $log = ChangeLog::where('kpi_id', $this->kpi2026->id)->where('field', 'master')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('7', $log->new_value);
    }

    public function test_reject_requires_note_and_keeps_kpi_unchanged(): void
    {
        $this->actingAs($this->submitter)
            ->post('/years/2026/kpi/'.$this->kpi2026->id.'/ajukan', [
                'plan_activity' => 'KPI Utama',
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target' => '7',
                'sort' => 1,
                'reason' => 'Naikkan target.',
            ]);

        $mcr = MasterChangeRequest::first();

        $this->actingAs($this->director)
            ->from('/persetujuan')
            ->post('/persetujuan/'.$mcr->id.'/tolak', ['review_note' => ''])
            ->assertSessionHasErrors('review_note');

        $this->assertSame('pending', $mcr->fresh()->status);

        $this->actingAs($this->director)
            ->post('/persetujuan/'.$mcr->id.'/tolak', ['review_note' => 'Tidak disetujui'])
            ->assertRedirect('/persetujuan');

        $mcr->refresh();
        $this->assertSame('rejected', $mcr->status);
        $this->assertSame('Tidak disetujui', $mcr->review_note);

        $this->assertEquals(5.0, (float) $this->kpi2026->fresh()->target_number);

        $this->assertSame(
            0,
            ChangeLog::where('kpi_id', $this->kpi2026->id)->where('field', 'master')->count()
        );
    }

    public function test_cross_division_guards(): void
    {
        $this->actingAs($this->submitter)
            ->post('/years/2027/kpi/'.$this->kpi2027->id.'/ajukan', [
                'plan_activity' => 'KPI Divisi B',
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target' => '7',
                'sort' => 1,
                'reason' => 'Naikkan target.',
            ])
            ->assertForbidden();

        $this->assertSame(0, MasterChangeRequest::count());

        $mcrB = MasterChangeRequest::create([
            'division_id' => $this->divisionB->id,
            'year_id' => $this->year2027->id,
            'kpi_id' => $this->kpi2027->id,
            'type' => 'kpi_update',
            'payload' => [
                'before' => [
                    'plan_activity' => 'KPI Divisi B',
                    'satuan' => 'Day',
                    'indikator' => 'A(-)',
                    'target_number' => 5.0,
                    'target_month' => null,
                    'sort' => 1,
                ],
                'after' => [
                    'plan_activity' => 'KPI Divisi B',
                    'satuan' => 'Day',
                    'indikator' => 'A(-)',
                    'target_number' => 7.0,
                    'target_month' => null,
                    'sort' => 1,
                ],
            ],
            'reason' => 'Naikkan target.',
            'status' => 'pending',
            'requested_by' => $this->submitter->id,
        ]);

        $this->actingAs($this->director)
            ->post('/persetujuan/'.$mcrB->id.'/setujui')
            ->assertForbidden();

        $this->assertSame('pending', $mcrB->fresh()->status);

        $this->actingAs($this->directorB)
            ->post('/persetujuan/'.$mcrB->id.'/setujui')
            ->assertRedirect('/persetujuan');

        $this->assertSame('approved', $mcrB->fresh()->status);
    }

    public function test_admin_can_approve_other_division_request(): void
    {
        $mcrB = MasterChangeRequest::create([
            'division_id' => $this->divisionB->id,
            'year_id' => $this->year2027->id,
            'kpi_id' => $this->kpi2027->id,
            'type' => 'kpi_update',
            'payload' => [
                'before' => [
                    'plan_activity' => 'KPI Divisi B',
                    'satuan' => 'Day',
                    'indikator' => 'A(-)',
                    'target_number' => 5.0,
                    'target_month' => null,
                    'sort' => 1,
                ],
                'after' => [
                    'plan_activity' => 'KPI Divisi B',
                    'satuan' => 'Day',
                    'indikator' => 'A(-)',
                    'target_number' => 7.0,
                    'target_month' => null,
                    'sort' => 1,
                ],
            ],
            'reason' => 'Naikkan target.',
            'status' => 'pending',
            'requested_by' => $this->submitter->id,
        ]);

        $this->actingAs($this->admin)
            ->post('/persetujuan/'.$mcrB->id.'/setujui')
            ->assertRedirect('/persetujuan');

        $this->assertSame('approved', $mcrB->fresh()->status);
        $this->assertEquals(7.0, (float) $this->kpi2027->fresh()->target_number);
    }

    public function test_approve_is_idempotent(): void
    {
        $this->actingAs($this->submitter)
            ->post('/years/2026/kpi/'.$this->kpi2026->id.'/ajukan', [
                'plan_activity' => 'KPI Utama',
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target' => '7',
                'sort' => 1,
                'reason' => 'Naikkan target.',
            ]);

        $mcr = MasterChangeRequest::first();

        $this->actingAs($this->director)
            ->post('/persetujuan/'.$mcr->id.'/setujui')
            ->assertRedirect('/persetujuan');

        $appliedAt = $mcr->fresh()->applied_at;

        $this->assertNotNull($appliedAt);

        $this->actingAs($this->director)
            ->from('/persetujuan')
            ->post('/persetujuan/'.$mcr->id.'/setujui')
            ->assertRedirect('/persetujuan')
            ->assertSessionHasErrors('request');

        $this->assertSame(
            1,
            ChangeLog::where('kpi_id', $this->kpi2026->id)->where('field', 'master')->count()
        );

        $this->assertTrue($appliedAt->equalTo($mcr->fresh()->applied_at));
        $this->assertEquals(7.0, (float) $this->kpi2026->fresh()->target_number);
    }

    public function test_archived_year_cannot_be_requested(): void
    {
        $this->actingAs($this->submitter)
            ->post('/years/2025/kpi/'.$this->kpi2025->id.'/ajukan', [
                'plan_activity' => 'X',
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target' => '7',
                'sort' => 1,
                'reason' => 'Naikkan target.',
            ])
            ->assertForbidden();

        $this->assertSame(0, MasterChangeRequest::count());
    }

    public function test_submitting_without_changes_is_rejected(): void
    {
        $this->actingAs($this->submitter)
            ->from('/years/2026/kpi/'.$this->kpi2026->id.'/ajukan')
            ->post('/years/2026/kpi/'.$this->kpi2026->id.'/ajukan', [
                'plan_activity' => 'KPI Utama',
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target' => '5',
                'sort' => 1,
                'reason' => 'Tidak ada perubahan',
            ])
            ->assertRedirect('/years/2026/kpi/'.$this->kpi2026->id.'/ajukan')
            ->assertSessionHasErrors('reason');

        $this->assertSame(0, MasterChangeRequest::count());
    }

    private function makeUser(string $role, int $divisionId): User
    {
        return User::create([
            'name' => ucfirst($role).' Satu',
            'username' => $role.'_'.substr((string) $divisionId, 0, 4),
            'email' => null,
            'role' => $role,
            'division_id' => $divisionId,
            'password' => 'secret-123',
        ]);
    }
}
