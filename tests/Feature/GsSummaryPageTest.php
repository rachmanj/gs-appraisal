<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Division;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsSummaryPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_ringkasan_page_shows_dept_score_and_distribution(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->get('/years/2025/ringkasan');

        $response->assertOk();
        $response->assertSee('0.9929');
        $this->assertMatchesRegularExpression(
            '/<td>\s*21\s*<\/td>\s*<td>\s*8\s*<\/td>\s*<td>\s*0\s*<\/td>\s*<td>\s*0\s*<\/td>\s*<td>\s*5\s*<\/td>/',
            $response->getContent()
        );
    }

    public function test_staff_can_open_ringkasan(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $staff = $this->makeStaff();

        $this->actingAs($staff)
            ->get('/years/2025/ringkasan')
            ->assertOk();
    }

    public function test_admin_can_save_signatory_dates(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();

        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->post('/years/2026/signatories', [
            'manager_name' => 'RACHMAN YULIKISWANTO',
            'gm_operation_name' => 'ACHMAD FAONIZAN',
            'finance_director_name' => 'M. REZA',
            'operation_director_name' => 'AGUS TRIYANTO',
            'manager_signed_date' => '2026-01-15',
            'gm_operation_signed_date' => '2026-01-16',
            'finance_director_signed_date' => '2026-01-17',
            'operation_director_signed_date' => '2026-01-18',
        ]);

        $response->assertRedirect('/years/2026/ringkasan');

        $year = AppraisalYear::where('year', 2026)->first();

        $this->assertSame('2026-01-15', $year->manager_signed_date->format('Y-m-d'));
        $this->assertSame('2026-01-16', $year->gm_operation_signed_date->format('Y-m-d'));
        $this->assertSame('2026-01-17', $year->finance_director_signed_date->format('Y-m-d'));
        $this->assertSame('2026-01-18', $year->operation_director_signed_date->format('Y-m-d'));

        $log = ChangeLog::where('year_id', $year->id)->where('field', 'signatory')->first();

        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->user_id);
    }

    public function test_save_only_dates_keeps_existing_names(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();

        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post('/years/2026/signatories', [
            'manager_signed_date' => '2026-01-15',
            'gm_operation_signed_date' => '2026-01-16',
            'finance_director_signed_date' => '2026-01-17',
            'operation_director_signed_date' => '2026-01-18',
        ])->assertRedirect('/years/2026/ringkasan');

        $year = AppraisalYear::where('year', 2026)->first();

        $this->assertSame('RACHMAN YULIKISWANTO', $year->manager_name);
        $this->assertSame('ACHMAD FAONIZAN', $year->gm_operation_name);
        $this->assertSame('M. REZA', $year->finance_director_name);
        $this->assertSame('AGUS TRIYANTO', $year->operation_director_name);
    }

    public function test_save_single_date_keeps_other_dates(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();

        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post('/years/2026/signatories', [
            'manager_signed_date' => '2026-01-15',
            'gm_operation_signed_date' => '2026-01-16',
            'finance_director_signed_date' => '2026-01-17',
            'operation_director_signed_date' => '2026-01-18',
        ])->assertRedirect('/years/2026/ringkasan');

        $this->actingAs($admin)->post('/years/2026/signatories', [
            'manager_signed_date' => '2026-02-20',
        ])->assertRedirect('/years/2026/ringkasan');

        $year = AppraisalYear::where('year', 2026)->first();

        $this->assertSame('2026-02-20', $year->manager_signed_date->format('Y-m-d'));
        $this->assertSame('2026-01-16', $year->gm_operation_signed_date->format('Y-m-d'));
        $this->assertSame('2026-01-17', $year->finance_director_signed_date->format('Y-m-d'));
        $this->assertSame('2026-01-18', $year->operation_director_signed_date->format('Y-m-d'));
    }

    public function test_signatories_rejected_for_archived_year(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post('/years/2025/signatories', [
                'manager_signed_date' => '2026-01-15',
                'gm_operation_signed_date' => '2026-01-16',
                'finance_director_signed_date' => '2026-01-17',
                'operation_director_signed_date' => '2026-01-18',
            ])
            ->assertStatus(423);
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

    private function makeStaff(): User
    {
        $division = Division::firstOrCreate(['code' => 'ACC_IT'], ['name' => 'ACCOUNTING & IT']);

        return User::create([
            'name' => 'Staff Satu',
            'username' => 'staff1',
            'email' => null,
            'role' => 'staff',
            'division_id' => $division->id,
            'password' => 'secret-123',
        ]);
    }
}
