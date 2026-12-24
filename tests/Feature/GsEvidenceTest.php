<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Division;
use App\Models\EvidenceFile;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GsEvidenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_two_pdfs_creates_records_and_files(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $staff = $this->makeUser('staff', 'staff1');

        $this->actingAs($staff)
            ->post("/kpi/{$kpi->id}/bulan/3/bukti", [
                'bukti' => [
                    UploadedFile::fake()->create('laporan.pdf', 100, 'application/pdf'),
                    UploadedFile::fake()->create('bukti_2.pdf', 200, 'application/pdf'),
                ],
            ])
            ->assertRedirect("/kpi/{$kpi->id}/bulan/3");

        $this->assertSame(2, EvidenceFile::count());

        $names = EvidenceFile::pluck('original_name')->all();
        sort($names);
        $this->assertSame(['bukti_2.pdf', 'laporan.pdf'], $names);

        foreach (EvidenceFile::all() as $file) {
            $this->assertSame($staff->id, $file->uploaded_by);
            $this->assertNotNull($file->uploaded_at);
            $this->assertStringStartsWith("{$year->year}/{$kpi->id}/3/", $file->stored_path);
            Storage::disk('evidence')->assertExists($file->stored_path);
        }

        $this->assertSame(2, ChangeLog::where('field', 'evidence_added')->count());
    }

    public function test_file_larger_than_10mb_is_rejected(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $staff = $this->makeUser('staff', 'staff1');

        $this->actingAs($staff)
            ->postJson("/kpi/{$kpi->id}/bulan/3/bukti", [
                'bukti' => [
                    UploadedFile::fake()->create('besar.pdf', 10241, 'application/pdf'),
                ],
            ])
            ->assertStatus(422);

        $this->assertSame(0, EvidenceFile::count());
    }

    public function test_unggah_file_tak_valid_menampilkan_galat(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $staff = $this->makeUser('staff', 'staff1');

        $this->actingAs($staff)
            ->post("/kpi/{$kpi->id}/bulan/1/bukti", [
                'bukti' => [
                    UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'),
                ],
            ])
            ->assertSessionHasErrors('bukti.0');

        $this->actingAs($staff)
            ->get("/kpi/{$kpi->id}/bulan/1")
            ->assertSee('bukti', false);
    }

    public function test_upload_docx_shows_indonesian_mime_error(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $staff = $this->makeUser('staff', 'staff1');

        $response = $this->actingAs($staff)
            ->postJson("/kpi/{$kpi->id}/bulan/3/bukti", [
                'bukti' => [
                    UploadedFile::fake()->create('dokumen.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
                ],
            ])
            ->assertStatus(422);

        $response->assertJsonValidationErrors('bukti.0');
        $this->assertStringContainsString('Jenis berkas tidak didukung', $response->getContent());

        $this->assertSame(0, EvidenceFile::count());
    }

    public function test_upload_11mb_file_shows_size_error(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $staff = $this->makeUser('staff', 'staff1');

        $response = $this->actingAs($staff)
            ->postJson("/kpi/{$kpi->id}/bulan/3/bukti", [
                'bukti' => [
                    UploadedFile::fake()->create('besar.pdf', 11000, 'application/pdf'),
                ],
            ])
            ->assertStatus(422);

        $response->assertJsonValidationErrors('bukti.0');
        $this->assertStringContainsString('melebihi 10 MB', $response->getContent());

        $this->assertSame(0, EvidenceFile::count());
    }

    public function test_upload_without_file_shows_required_error(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $staff = $this->makeUser('staff', 'staff1');

        $response = $this->actingAs($staff)
            ->postJson("/kpi/{$kpi->id}/bulan/3/bukti", [
                'bukti' => [],
            ])
            ->assertStatus(422);

        $response->assertJsonValidationErrors('bukti');
        $this->assertStringContainsString('Pilih minimal satu berkas bukti.', $response->getContent());

        $this->assertSame(0, EvidenceFile::count());
    }

    public function test_exe_file_is_rejected(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $staff = $this->makeUser('staff', 'staff1');

        $this->actingAs($staff)
            ->postJson("/kpi/{$kpi->id}/bulan/3/bukti", [
                'bukti' => [
                    UploadedFile::fake()->create('virus.exe', 100, 'application/x-msdownload'),
                ],
            ])
            ->assertStatus(422);

        $this->assertSame(0, EvidenceFile::count());
    }

    public function test_staff_cannot_delete_other_users_file(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $owner = $this->makeUser('staff', 'owner1');
        $other = $this->makeUser('staff', 'other1');

        $file = EvidenceFile::create([
            'kpi_id' => $kpi->id,
            'month' => 3,
            'original_name' => 'milik-orang.pdf',
            'stored_path' => "{$year->year}/{$kpi->id}/3/milik-orang.pdf",
            'mime' => 'application/pdf',
            'size' => 100,
            'uploaded_by' => $owner->id,
            'uploaded_at' => now(),
        ]);

        $this->actingAs($other)
            ->delete("/bukti/{$file->id}")
            ->assertForbidden();

        $file->refresh();
        $this->assertNull($file->deleted_at);
    }

    public function test_uploader_can_soft_delete_own_file(): void
    {
        Storage::fake('evidence');

        $year = $this->makeYear('open');
        $kpi = $this->makeKpi($year->id);
        $owner = $this->makeUser('staff', 'owner1');

        $file = EvidenceFile::create([
            'kpi_id' => $kpi->id,
            'month' => 3,
            'original_name' => 'milik-sendiri.pdf',
            'stored_path' => "{$year->year}/{$kpi->id}/3/milik-sendiri.pdf",
            'mime' => 'application/pdf',
            'size' => 100,
            'uploaded_by' => $owner->id,
            'uploaded_at' => now(),
        ]);

        $this->actingAs($owner)
            ->delete("/bukti/{$file->id}")
            ->assertRedirect("/kpi/{$kpi->id}/bulan/3");

        $this->assertSame(1, EvidenceFile::count());

        $file->refresh();
        $this->assertNotNull($file->deleted_at);
        $this->assertSame($owner->id, $file->deleted_by);

        $log = ChangeLog::where('field', 'evidence_deleted')->first();
        $this->assertNotNull($log);
        $this->assertSame('milik-sendiri.pdf', $log->old_value);
        $this->assertNull($log->new_value);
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
