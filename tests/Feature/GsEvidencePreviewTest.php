<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\Division;
use App\Models\EvidenceFile;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GsEvidencePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_view_evidence_file(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $user = $this->makeUser('staff', 'staff1');

        $file = EvidenceFile::create([
            'kpi_id' => $kpi->id,
            'month' => 3,
            'original_name' => 'bukti.png',
            'stored_path' => "{$year->year}/{$kpi->id}/3/bukti.png",
            'mime' => 'image/png',
            'size' => 100,
            'uploaded_by' => $user->id,
            'uploaded_at' => now(),
        ]);
        Storage::disk('evidence')->put($file->stored_path, 'fake');

        $this->get(route('evidence.show', $file))
            ->assertRedirect('/login');
    }

    public function test_owner_can_view_uploaded_png_inline(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $staff = $this->makeUser('staff', 'staff1');

        $this->actingAs($staff)
            ->post("/kpi/{$kpi->id}/bulan/3/bukti", [
                'bukti' => [
                    UploadedFile::fake()->image('bukti.png', 10, 10),
                ],
            ])
            ->assertRedirect("/kpi/{$kpi->id}/bulan/3");

        $file = EvidenceFile::first();
        $this->assertNotNull($file);

        $response = $this->actingAs($staff)
            ->get(route('evidence.show', $file));

        $response->assertOk();
        $this->assertStringStartsWith('image/', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('inline', (string) $response->headers->get('content-disposition'));
    }

    public function test_deleted_file_returns_404(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $user = $this->makeUser('staff', 'staff1');

        $file = EvidenceFile::create([
            'kpi_id' => $kpi->id,
            'month' => 3,
            'original_name' => 'bukti.png',
            'stored_path' => "{$year->year}/{$kpi->id}/3/bukti.png",
            'mime' => 'image/png',
            'size' => 100,
            'uploaded_by' => $user->id,
            'uploaded_at' => now(),
            'deleted_at' => now(),
            'deleted_by' => $user->id,
        ]);
        Storage::disk('evidence')->put($file->stored_path, 'fake');

        $this->actingAs($user)
            ->get(route('evidence.show', $file))
            ->assertNotFound();
    }

    public function test_evidence_page_lists_file_and_show_url(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $user = $this->makeUser('staff', 'staff1');

        $file = EvidenceFile::create([
            'kpi_id' => $kpi->id,
            'month' => 3,
            'original_name' => 'bukti-3.png',
            'stored_path' => "{$year->year}/{$kpi->id}/3/bukti-3.png",
            'mime' => 'image/png',
            'size' => 2048,
            'uploaded_by' => $user->id,
            'uploaded_at' => now(),
        ]);
        Storage::disk('evidence')->put($file->stored_path, 'fake');

        $this->actingAs($user)
            ->get(route('matrix.cell.evidence', [$kpi->id, 3]))
            ->assertOk()
            ->assertSee($file->original_name)
            ->assertSee(route('evidence.show', $file));
    }

    public function test_evidence_modal_contains_title(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $user = $this->makeUser('staff', 'staff1');

        $file = EvidenceFile::create([
            'kpi_id' => $kpi->id,
            'month' => 3,
            'original_name' => 'bukti-3.png',
            'stored_path' => "{$year->year}/{$kpi->id}/3/bukti-3.png",
            'mime' => 'image/png',
            'size' => 2048,
            'uploaded_by' => $user->id,
            'uploaded_at' => now(),
        ]);
        Storage::disk('evidence')->put($file->stored_path, 'fake');

        $this->actingAs($user)
            ->get(route('matrix.cell.evidence', [$kpi->id, 3]).'?modal=1')
            ->assertOk()
            ->assertSee('data-modal-title');
    }

    public function test_matrix_page_shows_preview_link_for_cells_with_evidence(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $user = $this->makeUser('staff', 'staff1');

        EvidenceFile::create([
            'kpi_id' => $kpi->id,
            'month' => 3,
            'original_name' => 'bukti-3.png',
            'stored_path' => "{$year->year}/{$kpi->id}/3/bukti-3.png",
            'mime' => 'image/png',
            'size' => 2048,
            'uploaded_by' => $user->id,
            'uploaded_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('matrix.index', $year->year))
            ->assertOk()
            ->assertSee(route('matrix.cell.evidence', [$kpi->id, 3]));
    }

    public function test_archived_year_still_allows_evidence_preview(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('archived');
        $kpi = $this->makeKpi($year->id);
        $user = $this->makeUser('staff', 'staff1');

        $file = EvidenceFile::create([
            'kpi_id' => $kpi->id,
            'month' => 3,
            'original_name' => 'bukti-arsip.png',
            'stored_path' => "{$year->year}/{$kpi->id}/3/bukti-arsip.png",
            'mime' => 'image/png',
            'size' => 100,
            'uploaded_by' => $user->id,
            'uploaded_at' => now(),
        ]);
        Storage::disk('evidence')->put($file->stored_path, 'fake');

        $this->actingAs($user)
            ->get(route('matrix.cell.evidence', [$kpi->id, 3]))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('evidence.show', $file))
            ->assertOk();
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
            'plan_activity' => 'KPI Bukti',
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
