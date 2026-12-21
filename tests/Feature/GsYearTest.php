<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsYearTest extends TestCase
{
    use RefreshDatabase;

    public function test_copy_year_2025_to_2026(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();

        $year = AppraisalYear::where('year', 2026)->first();

        $this->assertNotNull($year);
        $this->assertSame('open', $year->status);
        $this->assertSame(56, Kpi::where('year_id', $year->id)->count());
        $this->assertSame(5, KpiCategory::where('year_id', $year->id)->count());
        $this->assertSame(0, KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year->id))->count());
    }

    public function test_copy_year_carries_signatory_names_and_nulls_dates_and_realisasi(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $source = AppraisalYear::where('year', 2025)->first();
        $source->update([
            'manager_signed_date' => '2025-12-01',
            'gm_operation_signed_date' => '2025-12-02',
            'finance_director_signed_date' => '2025-12-03',
            'operation_director_signed_date' => '2025-12-04',
        ]);

        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();

        $target = AppraisalYear::where('year', 2026)->first();

        $this->assertNotNull($target);
        $this->assertSame($source->manager_name, $target->manager_name);
        $this->assertSame($source->finance_director_name, $target->finance_director_name);
        $this->assertSame($source->operation_director_name, $target->operation_director_name);
        $this->assertSame($source->gm_operation_name, $target->gm_operation_name);

        $this->assertNull($target->manager_signed_date);
        $this->assertNull($target->gm_operation_signed_date);
        $this->assertNull($target->finance_director_signed_date);
        $this->assertNull($target->operation_director_signed_date);

        $this->assertSame(0, Kpi::where('year_id', $target->id)->whereNotNull('annual_realisasi')->count());
    }

    public function test_archived_year_rejects_edit(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $admin = $this->makeAdmin();
        $kpi = Kpi::whereHas('year', fn ($q) => $q->where('year', 2025))->first();

        $this->actingAs($admin)
            ->get('/years/2025/kpi/'.$kpi->id.'/edit')
            ->assertForbidden();

        $this->actingAs($admin)
            ->put('/years/2025/kpi/'.$kpi->id, [
                'plan_activity' => 'Berubah',
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target' => '0',
                'sort' => 1,
            ])
            ->assertForbidden();
    }

    public function test_admin_can_edit_open_year_and_it_logs_change(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();

        $admin = $this->makeAdmin();
        $kpi = Kpi::whereHas('year', fn ($q) => $q->where('year', 2026))->first();

        $this->actingAs($admin)
            ->put('/years/2026/kpi/'.$kpi->id, [
                'plan_activity' => 'Berubah',
                'satuan' => 'Day',
                'indikator' => 'A(-)',
                'target' => '5',
                'sort' => 1,
            ])
            ->assertRedirect('/years/2026');

        $kpi->refresh();
        $this->assertSame('Berubah', $kpi->plan_activity);
        $this->assertEquals(5.0, (float) $kpi->target_number);

        $log = ChangeLog::where('kpi_id', $kpi->id)->where('field', 'master')->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->user_id);
    }

    public function test_archive_open_and_close_logs_change(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post('/years/2025/archive/open')
            ->assertRedirect('/years/2025');

        $year = AppraisalYear::where('year', 2025)->first();
        $this->assertSame('open', $year->status);

        $this->actingAs($admin)
            ->post('/years/2025/archive/close')
            ->assertRedirect('/years/2025');

        $year->refresh();
        $this->assertSame('archived', $year->status);

        $logs = ChangeLog::where('year_id', $year->id)->where('field', 'year')->get();
        $this->assertCount(2, $logs);
        $this->assertSame($admin->id, $logs->first()->user_id);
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
}
