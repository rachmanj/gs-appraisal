<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Kpi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_page_is_accessible_and_lists_change_logs(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $admin = $this->makeAdmin();
        $year = AppraisalYear::where('year', 2025)->firstOrFail();
        $kpi = Kpi::where('year_id', $year->id)->firstOrFail();

        ChangeLog::create([
            'year_id' => $year->id,
            'kpi_id' => $kpi->id,
            'month' => 1,
            'field' => 'realisasi',
            'old_value' => '10',
            'new_value' => 'UNIK-SEBELAS-RIBU',
            'user_id' => $admin->id,
            'created_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get('/riwayat');

        $response->assertOk();
        $response->assertSee('UNIK-SEBELAS-RIBU');
        $response->assertSee($kpi->plan_activity);
    }

    public function test_history_filter_by_kpi_narrows_results(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $admin = $this->makeAdmin();
        $year = AppraisalYear::where('year', 2025)->firstOrFail();

        $kpis = Kpi::where('year_id', $year->id)->orderBy('sort')->take(2)->get();
        [$kpiA, $kpiB] = [$kpis[0], $kpis[1]];

        ChangeLog::create([
            'year_id' => $year->id,
            'kpi_id' => $kpiA->id,
            'field' => 'realisasi',
            'old_value' => '1',
            'new_value' => 'MARKER-KPI-A',
            'user_id' => $admin->id,
            'created_at' => now(),
        ]);

        ChangeLog::create([
            'year_id' => $year->id,
            'kpi_id' => $kpiB->id,
            'field' => 'realisasi',
            'old_value' => '2',
            'new_value' => 'MARKER-KPI-B',
            'user_id' => $admin->id,
            'created_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get('/riwayat?kpi_id='.$kpiA->id);

        $response->assertOk();
        $response->assertSee('MARKER-KPI-A');
        $response->assertDontSee('MARKER-KPI-B');
    }

    public function test_master_log_renders_human_readable_diff(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $admin = $this->makeAdmin();
        $year = AppraisalYear::where('year', 2025)->firstOrFail();
        $kpi = Kpi::where('year_id', $year->id)->firstOrFail();

        ChangeLog::create([
            'year_id' => $year->id,
            'kpi_id' => $kpi->id,
            'field' => 'master',
            'old_value' => json_encode([
                'plan_activity' => 'Aplikasi Fleet Management System (FMS, sinkronisasi dgn car track)',
                'satuan' => 'Month',
                'indikator' => 'A(-)',
                'target_number' => null,
                'target_month' => 7,
                'sort' => 18,
            ]),
            'new_value' => json_encode([
                'plan_activity' => 'Pembuatan Aplikasi Pratasaba ERP',
                'satuan' => 'Month',
                'indikator' => 'A(-)',
                'target_number' => null,
                'target_month' => 12,
                'sort' => 18,
            ]),
            'user_id' => $admin->id,
            'created_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get('/riwayat');

        $response->assertOk();
        $response->assertSee('Plan Activity');
        $response->assertSee('Aplikasi Fleet Management System');
        $response->assertSee('Pembuatan Aplikasi Pratasaba ERP');
        $response->assertSee('Target');
        $response->assertDontSee('plan_activity');
    }

    public function test_master_log_without_changes_shows_no_change_message(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $admin = $this->makeAdmin();
        $year = AppraisalYear::where('year', 2025)->firstOrFail();
        $kpi = Kpi::where('year_id', $year->id)->firstOrFail();

        $snapshot = [
            'plan_activity' => 'Kegiatan Tetap',
            'satuan' => 'Month',
            'indikator' => 'A(-)',
            'target_number' => null,
            'target_month' => 7,
            'sort' => 1,
        ];

        ChangeLog::create([
            'year_id' => $year->id,
            'kpi_id' => $kpi->id,
            'field' => 'master',
            'old_value' => json_encode($snapshot),
            'new_value' => json_encode($snapshot),
            'user_id' => $admin->id,
            'created_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get('/riwayat');

        $response->assertOk();
        $response->assertSee('Tanpa perubahan');
        $response->assertDontSee('plan_activity');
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
