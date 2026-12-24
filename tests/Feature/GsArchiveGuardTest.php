<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GsArchiveGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_archived_year_rejects_value_update(): void
    {
        $year = $this->makeYear('archived');
        $kpi = $this->makeKpi($year->id);
        $staff = $this->makeUser('staff', 'staff1');

        $this->actingAs($staff)
            ->put("/kpi/{$kpi->id}/bulan/3", ['realisasi' => '5'])
            ->assertStatus(423);

        $this->assertSame(0, KpiMonthValue::where('kpi_id', $kpi->id)->count());
    }

    public function test_archived_year_rejects_evidence_upload(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('archived');
        $kpi = $this->makeKpi($year->id);
        $staff = $this->makeUser('staff', 'staff1');

        $this->actingAs($staff)
            ->post("/kpi/{$kpi->id}/bulan/3/bukti", [
                'bukti' => [
                    UploadedFile::fake()->create('a.pdf', 100, 'application/pdf'),
                ],
            ])
            ->assertStatus(423);
    }

    public function test_after_admin_opens_archive_update_succeeds(): void
    {
        $year = $this->makeYear('archived');
        $kpi = $this->makeKpi($year->id);
        $admin = $this->makeUser('admin', 'rachmanj');
        $staff = $this->makeUser('staff', 'staff1');

        $this->actingAs($admin)
            ->post("/years/{$year->year}/archive/open")
            ->assertRedirect("/years/{$year->year}");

        $year->refresh();
        $this->assertSame('open', $year->status);

        $this->actingAs($staff)
            ->put("/kpi/{$kpi->id}/bulan/3", ['realisasi' => '5'])
            ->assertRedirect("/years/{$year->year}/matriks");

        $this->assertSame(1, KpiMonthValue::where('kpi_id', $kpi->id)->count());
    }

    private function makeYear(string $status): AppraisalYear
    {
        $division = Division::firstOrCreate(['code' => 'ACC_IT'], ['name' => 'ACCOUNTING & IT']);

        return AppraisalYear::create([
            'division_id' => $division->id,
            'year' => 2025,
            'status' => $status,
            'archived_at' => $status === 'archived' ? now() : null,
        ]);
    }

    private function makeKpi(int $yearId): Kpi
    {
        $category = KpiCategory::firstOrCreate(
            ['year_id' => $yearId, 'name' => 'Div Performance'],
            ['sort' => 1]
        );

        return Kpi::create([
            'year_id' => $yearId,
            'category_id' => $category->id,
            'sort' => 1,
            'plan_activity' => 'KPI Arsip',
            'satuan' => 'Day',
            'indikator' => 'A(-)',
            'target_number' => 5,
            'is_active' => true,
        ]);
    }

    private function makeUser(string $role, string $username): User
    {
        $division = Division::firstOrCreate(['code' => 'ACC_IT'], ['name' => 'ACCOUNTING & IT']);

        return User::create([
            'name' => ucfirst($username),
            'username' => $username,
            'email' => null,
            'role' => $role,
            'division_id' => $role === 'admin' ? null : $division->id,
            'password' => 'secret-123',
        ]);
    }
}
