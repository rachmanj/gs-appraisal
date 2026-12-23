<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Kpi;
use App\Models\User;
use Carbon\Carbon;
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

    public function test_history_time_column_renders_in_wita(): void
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
            'new_value' => 'MARKER-WITA',
            'user_id' => $admin->id,
            'created_at' => '2026-12-22 17:30:00',
        ]);

        $response = $this->actingAs($admin)->get('/riwayat');

        $response->assertOk();
        $response->assertSee('Waktu (WITA)');
        $response->assertSee('23/12/2026 01:30');
        $response->assertDontSee('22/12/2026 17:30');
    }

    public function test_waktu_helper_converts_to_wita(): void
    {
        $this->assertSame('23 Dec 2026 01:30', \App\Support\Waktu::wita(Carbon::parse('2026-12-22 17:30:00'), 'd M Y H:i'));
        $this->assertSame('-', \App\Support\Waktu::wita(null));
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

    public function test_history_paginates_default_25_per_page(): void
    {
        $admin = $this->seedLogs(60);

        $response = $this->actingAs($admin)->get('/riwayat');

        $response->assertOk();
        $response->assertSee('Menampilkan 1–25 dari 60');
        $response->assertSee('Berikutnya');
        $this->assertSame(26, substr_count($response->getContent(), '<tr>'));
    }

    public function test_history_page_three_shows_remaining_rows(): void
    {
        $admin = $this->seedLogs(60);

        $response = $this->actingAs($admin)->get('/riwayat?page=3');

        $response->assertOk();
        $response->assertSee('Menampilkan 51–60 dari 60');
        $this->assertSame(11, substr_count($response->getContent(), '<tr>'));
    }

    public function test_history_per_page_is_selectable_and_validated(): void
    {
        $admin = $this->seedLogs(60);

        $response = $this->actingAs($admin)->get('/riwayat?per_page=10');
        $response->assertOk();
        $response->assertSee('Menampilkan 1–10 dari 60');

        $fallback = $this->actingAs($admin)->get('/riwayat?per_page=999');
        $fallback->assertOk();
        $fallback->assertSee('Menampilkan 1–25 dari 60');
    }

    public function test_history_pagination_preserves_filters(): void
    {
        $admin = $this->seedLogs(60);

        $response = $this->actingAs($admin)->get('/riwayat?year=2025&per_page=10&page=2');

        $response->assertOk();
        $response->assertSee('year=2025');
        $response->assertSee('page=1');
    }

    public function test_history_single_page_renders_without_pagination_nav(): void
    {
        $admin = $this->seedLogs(5);

        $response = $this->actingAs($admin)->get('/riwayat');

        $response->assertOk();
        $response->assertDontSee('Menampilkan');
    }

    private function seedLogs(int $count): User
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $admin = $this->makeAdmin();
        $year = AppraisalYear::where('year', 2025)->firstOrFail();
        $kpi = Kpi::where('year_id', $year->id)->firstOrFail();

        for ($i = 1; $i <= $count; $i++) {
            ChangeLog::create([
                'year_id' => $year->id,
                'kpi_id' => $kpi->id,
                'month' => 1,
                'field' => 'realisasi',
                'old_value' => (string) $i,
                'new_value' => sprintf('LOG-%03d', $i),
                'user_id' => $admin->id,
                'created_at' => now()->subMinutes($count - $i),
            ]);
        }

        return $admin;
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
