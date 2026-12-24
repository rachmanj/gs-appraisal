<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsDivisionAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Division::firstOrCreate(['code' => 'ACC_IT'], ['name' => 'ACCOUNTING & IT']);
    }

    public function test_division_page_access_by_role(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get('/divisi')
            ->assertOk()
            ->assertSee('ACCOUNTING & IT')
            ->assertSee('FINANCE');

        foreach (['manager', 'staff', 'submitter', 'director'] as $role) {
            $this->actingAs($this->makeUser($role))
                ->get('/divisi')
                ->assertForbidden();
        }
    }

    public function test_admin_creates_division_with_normalized_code_and_departments(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post('/divisi', [
                'code' => ' ops ',
                'name' => 'OPERASI',
                'hero_departments' => 'Production, Plant',
            ])
            ->assertRedirect(route('divisions.index'));

        $division = Division::where('code', 'OPS')->first();

        $this->assertNotNull($division);
        $this->assertSame('OPERASI', $division->name);
        $this->assertSame(['Production', 'Plant'], $division->hero_departments);
    }

    public function test_hero_departments_are_normalized(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post('/divisi', [
                'code' => 'OPS',
                'name' => 'Operasi',
                'hero_departments' => 'Finance, , Finance,  Accounting ',
            ]);

        $division = Division::where('code', 'OPS')->first();
        $this->assertSame(['Finance', 'Accounting'], $division->hero_departments);

        $this->actingAs($admin)
            ->post('/divisi', [
                'code' => 'HR',
                'name' => 'HR',
                'hero_departments' => '  ',
            ]);

        $hr = Division::where('code', 'HR')->first();
        $this->assertSame([], $hr->hero_departments);
    }

    public function test_duplicate_code_is_rejected(): void
    {
        $admin = $this->makeAdmin();
        Division::create(['code' => 'OPS', 'name' => 'Operasi']);

        $countBefore = Division::count();

        $this->actingAs($admin)
            ->from(route('divisions.index'))
            ->post('/divisi', [
                'code' => 'ops',
                'name' => 'Operasi Lagi',
                'hero_departments' => '',
            ])
            ->assertSessionHasErrors('code');

        $this->assertSame($countBefore, Division::count());
    }

    public function test_admin_updates_division(): void
    {
        $admin = $this->makeAdmin();
        $division = Division::create(['code' => 'OPS', 'name' => 'Operasi', 'hero_departments' => ['Plant']]);

        $this->actingAs($admin)
            ->get("/divisi/{$division->id}/edit")
            ->assertOk()
            ->assertSee('Operasi');

        $this->actingAs($admin)
            ->put("/divisi/{$division->id}", [
                'code' => 'OPS',
                'name' => 'Operasional',
                'hero_departments' => 'Plant, Production',
            ])
            ->assertRedirect(route('divisions.index'));

        $division->refresh();

        $this->assertSame('Operasional', $division->name);
        $this->assertSame(['Plant', 'Production'], $division->hero_departments);
    }

    public function test_admin_adds_year_to_division_once(): void
    {
        $admin = $this->makeAdmin();
        $fin = Division::where('code', 'FIN')->firstOrFail();

        $this->actingAs($admin)
            ->post("/divisi/{$fin->id}/tahun", ['year' => 2027])
            ->assertRedirect(route('divisions.index'));

        $year = AppraisalYear::where('division_id', $fin->id)->where('year', 2027)->first();

        $this->assertNotNull($year);
        $this->assertSame('open', $year->status);
        $this->assertEquals(0.9000, (float) $year->bobot_dept);
        $this->assertEquals(0.1000, (float) $year->bobot_audit);

        $this->actingAs($admin)
            ->from(route('divisions.index'))
            ->post("/divisi/{$fin->id}/tahun", ['year' => 2027])
            ->assertSessionHasErrors('year');

        $this->assertSame(1, AppraisalYear::where('division_id', $fin->id)->where('year', 2027)->count());
    }

    public function test_admin_copies_master_year_into_fin_2027(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();

        $admin = $this->makeAdmin();
        $fin = Division::where('code', 'FIN')->firstOrFail();
        $accIt = Division::where('code', 'ACC_IT')->firstOrFail();

        $source = AppraisalYear::where('division_id', $accIt->id)->where('year', 2026)->firstOrFail();
        $this->copyMaster($source, $fin, 2026);

        $year2025 = AppraisalYear::where('division_id', $accIt->id)->where('year', 2025)->firstOrFail();
        $before = $this->snapshotYear($year2025->id);

        $this->actingAs($admin)
            ->post("/divisi/{$fin->id}/tahun/2027/salin", ['from' => 2026])
            ->assertRedirect(route('divisions.index'));

        $fin2027 = AppraisalYear::where('division_id', $fin->id)->where('year', 2027)->firstOrFail();

        $this->assertSame(56, $fin2027->kpis()->count());
        $this->assertSame(5, $fin2027->categories()->count());
        $this->assertSame(0, KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $fin2027->id))->count());

        $this->assertSame($before, $this->snapshotYear($year2025->id));
        $this->assertSame(56, $year2025->kpis()->count());
    }

    public function test_delete_division_with_years_is_rejected_and_empty_division_is_deleted(): void
    {
        $admin = $this->makeAdmin();
        $fin = Division::where('code', 'FIN')->firstOrFail();

        AppraisalYear::create(['division_id' => $fin->id, 'year' => 2027, 'status' => 'open']);

        $this->actingAs($admin)
            ->from(route('divisions.index'))
            ->delete("/divisi/{$fin->id}")
            ->assertSessionHasErrors('division');

        $this->assertDatabaseHas('divisions', ['id' => $fin->id]);

        $ops = Division::create(['code' => 'OPS', 'name' => 'Operasi']);

        $response = $this->actingAs($admin)
            ->get("/divisi/{$ops->id}/hapus/konfirmasi")
            ->assertOk();

        preg_match('/name="confirm_token" value="([^"]+)"/', $response->getContent(), $m);
        $this->assertNotEmpty($m, 'Token konfirmasi tidak ditemukan di halaman.');

        $this->actingAs($admin)
            ->from(route('divisions.index'))
            ->delete("/divisi/{$ops->id}", [
                'confirm' => 'HAPUS OPS',
                'password' => 'secret-123',
                'ack' => '1',
                'confirm_token' => $m[1],
            ])
            ->assertRedirect(route('divisions.index'));

        $this->assertDatabaseMissing('divisions', ['id' => $ops->id]);
    }

    public function test_matrix_scoped_by_division_after_fin_year_exists(): void
    {
        $admin = $this->makeAdmin();
        $fin = Division::where('code', 'FIN')->firstOrFail();

        $this->actingAs($admin)->post("/divisi/{$fin->id}/tahun", ['year' => 2027]);

        $this->actingAs($admin)
            ->get('/years/2027/matriks?division=FIN')
            ->assertOk();

        $this->actingAs($admin)
            ->get('/years/2027/matriks?division=ACC_IT')
            ->assertNotFound();
    }

    private function makeAdmin(): User
    {
        return User::create([
            'name' => 'Rachman Yulikiswanto',
            'username' => 'rachmanj',
            'email' => null,
            'role' => 'admin',
            'password' => 'secret-123',
        ]);
    }

    private function makeUser(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' Satu',
            'username' => $role.'_1',
            'email' => null,
            'role' => $role,
            'division_id' => Division::where('code', 'ACC_IT')->firstOrFail()->id,
            'password' => 'secret-123',
        ]);
    }

    private function copyMaster(AppraisalYear $source, Division $target, int $year): AppraisalYear
    {
        $targetYear = AppraisalYear::create([
            'division_id' => $target->id,
            'year' => $year,
            'status' => 'open',
            'manager_name' => $source->manager_name,
            'finance_director_name' => $source->finance_director_name,
            'operation_director_name' => $source->operation_director_name,
            'gm_operation_name' => $source->gm_operation_name,
            'bobot_dept' => $source->bobot_dept,
            'bobot_audit' => $source->bobot_audit,
        ]);

        foreach ($source->categories()->orderBy('sort')->get() as $category) {
            $newCategory = KpiCategory::create([
                'year_id' => $targetYear->id,
                'name' => $category->name,
                'sort' => $category->sort,
            ]);

            foreach ($category->kpis()->orderBy('sort')->get() as $kpi) {
                Kpi::create([
                    'year_id' => $targetYear->id,
                    'category_id' => $newCategory->id,
                    'sort' => $kpi->sort,
                    'plan_activity' => $kpi->plan_activity,
                    'satuan' => $kpi->satuan,
                    'indikator' => $kpi->indikator,
                    'target_number' => $kpi->target_number,
                    'target_month' => $kpi->target_month,
                    'annual_realisasi' => null,
                    'is_annual' => $kpi->is_annual,
                    'is_active' => $kpi->is_active,
                ]);
            }
        }

        return $targetYear;
    }

    private function snapshotYear(int $yearId): array
    {
        return KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $yearId))
            ->orderBy('id')
            ->get(['kpi_id', 'month', 'realisasi', 'realisasi_month', 'raw_value', 'remarks', 'legacy_evidence_text'])
            ->map(fn ($v) => [
                'kpi_id' => $v->kpi_id,
                'month' => $v->month,
                'realisasi' => $v->realisasi,
                'realisasi_month' => $v->realisasi_month,
                'raw_value' => $v->raw_value,
                'remarks' => $v->remarks,
                'legacy_evidence_text' => $v->legacy_evidence_text,
            ])
            ->all();
    }
}
