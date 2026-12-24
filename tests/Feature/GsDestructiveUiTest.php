<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiMonthValue;
use App\Models\User;
use App\Models\YearSnapshot;
use App\Services\YearCopyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class GsDestructiveUiTest extends TestCase
{
    use RefreshDatabase;

    private Division $division;

    private User $admin;

    private User $director;

    private User $staff;

    private User $manager;

    private User $submitter;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();
        $this->artisan('gs:import-year', ['year' => 2026, '--force' => true, '--confirm' => 2026])->assertSuccessful();

        $this->division = Division::where('code', 'ACC_IT')->firstOrFail();

        $this->admin = User::create([
            'name' => 'Admin',
            'username' => 'admin',
            'email' => null,
            'role' => 'admin',
            'division_id' => null,
            'password' => 'secret-123',
        ]);

        $this->director = $this->makeUser('director');
        $this->staff = $this->makeUser('staff');
        $this->manager = $this->makeUser('manager');
        $this->submitter = $this->makeUser('submitter');
    }

    public function test_division_page_has_danger_zone_with_confirm_links(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/divisi')
            ->assertOk();

        $response->assertSee('Zona berbahaya');
        $response->assertSee('/divisi/'.$this->division->id.'/tahun/2026/salin/konfirmasi?from=2025');
        $response->assertSee('/divisi/'.$this->division->id.'/hapus/konfirmasi');
        $response->assertDontSee('name="from"', false);
    }

    public function test_copy_confirm_page_shows_impact_and_is_admin_only(): void
    {
        $response = $this->actingAs($this->admin)
            ->get('/divisi/'.$this->division->id.'/tahun/2026/salin/konfirmasi?from=2025')
            ->assertOk();

        $response->assertSee('name="confirm"', false);
        $response->assertSee('name="password"', false);
        $response->assertSee('name="ack"', false);
        $response->assertSee('name="confirm_token"', false);
        $response->assertSee('62');
        $response->assertSee('744');

        foreach ([$this->staff, $this->manager, $this->submitter] as $user) {
            $this->actingAs($user)
                ->get('/divisi/'.$this->division->id.'/tahun/2026/salin/konfirmasi?from=2025')
                ->assertForbidden();
        }
    }

    public function test_delete_confirm_page_is_admin_only_and_destroy_requires_gate(): void
    {
        $div = Division::create(['code' => 'DIV_X', 'name' => 'Divisi X']);

        $this->actingAs($this->admin)
            ->get('/divisi/'.$div->id.'/hapus/konfirmasi')
            ->assertOk()
            ->assertSee('HAPUS DIV_X');

        foreach ([$this->staff, $this->manager, $this->submitter, $this->director] as $user) {
            $this->actingAs($user)
                ->get('/divisi/'.$div->id.'/hapus/konfirmasi')
                ->assertForbidden();
        }

        $token = $this->fetchDeleteToken($div->id);

        $this->actingAs($this->admin)
            ->delete('/divisi/'.$div->id, $this->deletePayload($token, ['confirm' => 'hapus DIV_X']), ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->assertDatabaseHas('divisions', ['id' => $div->id]);

        $token = $this->fetchDeleteToken($div->id);

        $this->actingAs($this->admin)
            ->delete('/divisi/'.$div->id, $this->deletePayload($token, ['password' => 'salah']), ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->assertDatabaseHas('divisions', ['id' => $div->id]);

        $expired = (string) Str::uuid();
        Cache::put('gs:confirm:'.$expired, [
            'user_id' => $this->admin->id,
            'division_id' => $div->id,
            'op' => 'division_delete',
        ], now()->subMinutes(11));

        $this->actingAs($this->admin)
            ->delete('/divisi/'.$div->id, $this->deletePayload($expired), ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->assertDatabaseHas('divisions', ['id' => $div->id]);

        $token = $this->fetchDeleteToken($div->id);

        $this->actingAs($this->admin)
            ->delete('/divisi/'.$div->id, $this->deletePayload($token))
            ->assertRedirect(route('divisions.index'));

        $this->assertDatabaseMissing('divisions', ['id' => $div->id]);
    }

    public function test_division_with_years_cannot_be_deleted_even_with_full_gate(): void
    {
        $this->actingAs($this->admin)
            ->get('/divisi/'.$this->division->id.'/hapus/konfirmasi')
            ->assertOk()
            ->assertSee('tidak bisa dihapus');

        $token = $this->fetchDeleteToken($this->division->id);

        $this->actingAs($this->admin)
            ->from(route('divisions.index'))
            ->delete('/divisi/'.$this->division->id, $this->deletePayload($token, ['confirm' => 'HAPUS ACC_IT']))
            ->assertSessionHasErrors('division');

        $this->assertDatabaseHas('divisions', ['id' => $this->division->id]);
    }

    public function test_division_page_lists_snapshots_with_restore_link(): void
    {
        app(YearCopyService::class)->copy($this->division, 2025, 2026, $this->admin, true);

        $snapshot = YearSnapshot::latest('id')->firstOrFail();

        $this->actingAs($this->admin)
            ->get('/divisi')
            ->assertOk()
            ->assertSee('2026')
            ->assertSee('62 KPI')
            ->assertSee('oleh admin')
            ->assertSee('/divisi/'.$this->division->id.'/snapshot/'.$snapshot->id.'/pulihkan/konfirmasi');
    }

    public function test_restore_confirm_page_is_admin_only_and_ownership_scoped(): void
    {
        app(YearCopyService::class)->copy($this->division, 2025, 2026, $this->admin, true);

        $snapshot = YearSnapshot::latest('id')->firstOrFail();

        $this->actingAs($this->admin)
            ->get('/divisi/'.$this->division->id.'/snapshot/'.$snapshot->id.'/pulihkan/konfirmasi')
            ->assertOk()
            ->assertSee('PULIHKAN 2026');

        foreach ([$this->staff, $this->manager, $this->submitter, $this->director] as $user) {
            $this->actingAs($user)
                ->get('/divisi/'.$this->division->id.'/snapshot/'.$snapshot->id.'/pulihkan/konfirmasi')
                ->assertForbidden();
        }

        $other = Division::create(['code' => 'OPS', 'name' => 'Operasi']);
        $otherSnapshot = YearSnapshot::create([
            'division_id' => $other->id,
            'year' => 2027,
            'source_year_id' => null,
            'from_year' => 2026,
            'payload' => [],
            'row_counts' => [],
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->get('/divisi/'.$this->division->id.'/snapshot/'.$otherSnapshot->id.'/pulihkan/konfirmasi')
            ->assertNotFound();
    }

    public function test_restore_requires_gate_and_restores_year_exactly(): void
    {
        app(YearCopyService::class)->copy($this->division, 2025, 2026, $this->admin, true);

        $snapshot = YearSnapshot::latest('id')->firstOrFail();

        $this->assertSame(56, Kpi::where('year_id', $this->year2026Id())->count());

        $token = $this->fetchRestoreToken($snapshot->id);

        $this->actingAs($this->admin)
            ->post($this->restoreUrl($snapshot->id), $this->restorePayload($token, ['confirm' => 'pulihkan 2026']), ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->actingAs($this->admin)
            ->post($this->restoreUrl($snapshot->id), $this->restorePayload($token, ['password' => 'salah']), ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->actingAs($this->admin)
            ->post($this->restoreUrl($snapshot->id), $this->restorePayload($token, ['ack' => null]), ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->actingAs($this->admin)
            ->post($this->restoreUrl($snapshot->id), $this->restorePayload('bogus-token'), ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assertSame(56, Kpi::where('year_id', $this->year2026Id())->count());

        $fresh = $this->fetchRestoreToken($snapshot->id);

        $this->actingAs($this->admin)
            ->post($this->restoreUrl($snapshot->id), $this->restorePayload($fresh))
            ->assertRedirect(route('divisions.index'));

        $this->assertSame(62, Kpi::where('year_id', $this->year2026Id())->count());
        $this->assertSame(744, KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $this->year2026Id()))->count());

        $snapshot->refresh();
        $this->assertNotNull($snapshot->restored_at);
        $this->assertSame($this->admin->id, $snapshot->restored_by);
    }

    public function test_cross_op_token_is_rejected(): void
    {
        app(YearCopyService::class)->copy($this->division, 2025, 2026, $this->admin, true);

        $snapshot = YearSnapshot::latest('id')->firstOrFail();

        $copyToken = $this->fetchCopyToken();

        $this->actingAs($this->admin)
            ->post($this->restoreUrl($snapshot->id), $this->restorePayload($copyToken), ['Accept' => 'application/json'])
            ->assertStatus(422);

        $restoreToken = $this->fetchRestoreToken($snapshot->id);

        $this->actingAs($this->admin)
            ->post($this->copyUrl(), $this->copyPayload($restoreToken), ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    private function copyUrl(): string
    {
        return '/divisi/'.$this->division->id.'/tahun/2026/salin';
    }

    private function restoreUrl(int $snapshotId): string
    {
        return '/divisi/'.$this->division->id.'/snapshot/'.$snapshotId.'/pulihkan';
    }

    private function year2026Id(): int
    {
        return AppraisalYear::where('division_id', $this->division->id)->where('year', 2026)->value('id');
    }

    private function fetchCopyToken(): string
    {
        $response = $this->actingAs($this->admin)
            ->get('/divisi/'.$this->division->id.'/tahun/2026/salin/konfirmasi?from=2025')
            ->assertOk();

        preg_match('/name="confirm_token" value="([^"]+)"/', $response->getContent(), $m);

        $this->assertNotEmpty($m, 'Token konfirmasi tidak ditemukan di halaman.');

        return $m[1];
    }

    private function fetchRestoreToken(int $snapshotId): string
    {
        $response = $this->actingAs($this->admin)
            ->get('/divisi/'.$this->division->id.'/snapshot/'.$snapshotId.'/pulihkan/konfirmasi')
            ->assertOk();

        preg_match('/name="confirm_token" value="([^"]+)"/', $response->getContent(), $m);

        $this->assertNotEmpty($m, 'Token konfirmasi tidak ditemukan di halaman.');

        return $m[1];
    }

    private function fetchDeleteToken(int $divisionId): string
    {
        $response = $this->actingAs($this->admin)
            ->get('/divisi/'.$divisionId.'/hapus/konfirmasi')
            ->assertOk();

        preg_match('/name="confirm_token" value="([^"]+)"/', $response->getContent(), $m);

        $this->assertNotEmpty($m, 'Token konfirmasi tidak ditemukan di halaman.');

        return $m[1];
    }

    private function copyPayload(string $token, array $overrides = []): array
    {
        return array_merge([
            'from' => 2025,
            'confirm' => 'SALIN 2026',
            'password' => 'secret-123',
            'ack' => '1',
            'confirm_token' => $token,
            'reason' => 'Perlu penyesuaian master tahun berjalan.',
        ], $overrides);
    }

    private function restorePayload(string $token, array $overrides = []): array
    {
        return array_merge([
            'confirm' => 'PULIHKAN 2026',
            'password' => 'secret-123',
            'ack' => '1',
            'confirm_token' => $token,
        ], $overrides);
    }

    private function deletePayload(string $token, array $overrides = []): array
    {
        return array_merge([
            'confirm' => 'HAPUS DIV_X',
            'password' => 'secret-123',
            'ack' => '1',
            'confirm_token' => $token,
        ], $overrides);
    }

    private function makeUser(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' Ui',
            'username' => $role.'_ui',
            'email' => null,
            'role' => $role,
            'division_id' => $this->division->id,
            'password' => 'secret-123',
        ]);
    }
}
