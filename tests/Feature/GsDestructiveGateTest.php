<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiMonthValue;
use App\Models\MasterChangeRequest;
use App\Models\User;
use App\Models\YearSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class GsDestructiveGateTest extends TestCase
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

    public function test_copy_without_confirm_token_is_rejected_and_year_intact(): void
    {
        $this->actingAs($this->admin)
            ->post($this->copyUrl(), [
                'from' => 2025,
                'confirm' => 'SALIN 2026',
                'password' => 'secret-123',
                'ack' => '1',
                'reason' => 'Tes tanpa token.',
            ], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assert2026Intact();
    }

    public function test_wrong_confirm_text_is_rejected(): void
    {
        $token = $this->fetchToken();

        foreach (['salin 2026', 'SALIN 2025', 'salin 2025'] as $wrong) {
            $this->actingAs($this->admin)
                ->post($this->copyUrl(), $this->validPayload($token, ['confirm' => $wrong]), ['Accept' => 'application/json'])
                ->assertStatus(422);
        }

        $this->assert2026Intact();
        $this->assertSame(0, MasterChangeRequest::count());
    }

    public function test_correct_confirm_passes_gate_and_creates_pending_request(): void
    {
        $token = $this->fetchToken();

        $this->actingAs($this->admin)
            ->post($this->copyUrl(), $this->validPayload($token), ['Accept' => 'application/json'])
            ->assertRedirect(route('divisions.index'));

        $mcr = MasterChangeRequest::where('type', 'year_copy')->first();

        $this->assertNotNull($mcr);
        $this->assertSame('pending', $mcr->status);
        $this->assertSame($this->admin->id, $mcr->requested_by);
        $this->assertSame(2025, $mcr->payload['from']);
        $this->assertSame(2026, $mcr->payload['to']);

        $this->assert2026Intact();
    }

    public function test_expired_token_is_rejected(): void
    {
        $expiredToken = (string) Str::uuid();

        Cache::put('gs:confirm:'.$expiredToken, [
            'user_id' => $this->admin->id,
            'division_id' => $this->division->id,
            'year' => 2026,
            'from' => 2025,
            'op' => 'year_copy',
        ], now()->subMinutes(11));

        $this->actingAs($this->admin)
            ->post($this->copyUrl(), $this->validPayload($expiredToken), ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assert2026Intact();
        $this->assertSame(0, MasterChangeRequest::count());
    }

    public function test_token_cannot_be_reused(): void
    {
        $token = $this->fetchToken();

        $this->actingAs($this->admin)
            ->post($this->copyUrl(), $this->validPayload($token), ['Accept' => 'application/json'])
            ->assertRedirect(route('divisions.index'));

        $this->actingAs($this->admin)
            ->post($this->copyUrl(), $this->validPayload($token), ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assert2026Intact();
        $this->assertSame(1, MasterChangeRequest::count());
    }

    public function test_token_bound_to_other_user_is_rejected(): void
    {
        $token = $this->fetchToken();

        $otherAdmin = User::create([
            'name' => 'Admin Lain',
            'username' => 'admin_lain',
            'email' => null,
            'role' => 'admin',
            'division_id' => null,
            'password' => 'secret-123',
        ]);

        $this->actingAs($otherAdmin)
            ->post($this->copyUrl(), $this->validPayload($token), ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assert2026Intact();
        $this->assertSame(0, MasterChangeRequest::count());
    }

    public function test_wrong_password_is_rejected(): void
    {
        $token = $this->fetchToken();

        $this->actingAs($this->admin)
            ->post($this->copyUrl(), $this->validPayload($token, ['password' => 'salah']), ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assert2026Intact();
        $this->assertSame(0, MasterChangeRequest::count());
    }

    public function test_unchecked_ack_is_rejected(): void
    {
        $token = $this->fetchToken();

        $this->actingAs($this->admin)
            ->post($this->copyUrl(), $this->validPayload($token, ['ack' => null]), ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->assert2026Intact();
        $this->assertSame(0, MasterChangeRequest::count());
    }

    public function test_director_approval_runs_copy_with_snapshot_and_log(): void
    {
        $token = $this->fetchToken();

        $this->actingAs($this->admin)
            ->post($this->copyUrl(), $this->validPayload($token), ['Accept' => 'application/json'])
            ->assertRedirect(route('divisions.index'));

        $mcr = MasterChangeRequest::where('type', 'year_copy')->firstOrFail();
        $this->assert2026Intact();

        $this->actingAs($this->director)
            ->post('/persetujuan/'.$mcr->id.'/setujui')
            ->assertRedirect('/persetujuan');

        $newYearId = $this->year2026Id();
        $this->assertSame(56, Kpi::where('year_id', $newYearId)->count());

        $mcr->refresh();
        $this->assertSame('approved', $mcr->status);
        $this->assertSame($this->director->id, $mcr->reviewed_by);
        $this->assertNotNull($mcr->reviewed_at);
        $this->assertNotNull($mcr->applied_at);

        $snapshot = YearSnapshot::latest('id')->first();
        $this->assertNotNull($snapshot);
        $this->assertSame(62, $snapshot->row_counts['kpis']);
        $this->assertSame(744, $snapshot->row_counts['kpi_month_values']);

        $log = ChangeLog::where('year_id', $newYearId)->where('field', 'year_copy')->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('"snapshot_id"', $log->new_value);
    }

    public function test_reject_requires_note_and_keeps_year_intact(): void
    {
        $token = $this->fetchToken();

        $this->actingAs($this->admin)
            ->post($this->copyUrl(), $this->validPayload($token), ['Accept' => 'application/json'])
            ->assertRedirect(route('divisions.index'));

        $mcr = MasterChangeRequest::where('type', 'year_copy')->firstOrFail();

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
        $this->assert2026Intact();
    }

    public function test_requester_cannot_approve_own_request(): void
    {
        $token = $this->fetchToken();

        $this->actingAs($this->admin)
            ->post($this->copyUrl(), $this->validPayload($token), ['Accept' => 'application/json'])
            ->assertRedirect(route('divisions.index'));

        $mcr = MasterChangeRequest::where('type', 'year_copy')->firstOrFail();

        $this->actingAs($this->admin)
            ->post('/persetujuan/'.$mcr->id.'/setujui')
            ->assertForbidden();

        $this->assertSame('pending', $mcr->fresh()->status);
        $this->assert2026Intact();
    }

    public function test_no_active_director_admin_runs_directly_with_snapshot(): void
    {
        $this->director->update(['is_active' => false]);

        $token = $this->fetchToken();

        $this->actingAs($this->admin)
            ->post($this->copyUrl(), $this->validPayload($token), ['Accept' => 'application/json'])
            ->assertRedirect(route('divisions.index'));

        $newYearId = $this->year2026Id();
        $this->assertSame(56, Kpi::where('year_id', $newYearId)->count());

        $snapshot = YearSnapshot::latest('id')->first();
        $this->assertNotNull($snapshot);
        $this->assertSame(62, $snapshot->row_counts['kpis']);

        $log = ChangeLog::where('year_id', $newYearId)->where('field', 'year_copy')->first();
        $this->assertNotNull($log);

        $decoded = json_decode($log->new_value, true);
        $this->assertTrue($decoded['tanpa_direktur']);
    }

    public function test_staff_manager_submitter_forbidden_on_confirm_and_copy(): void
    {
        foreach ([$this->staff, $this->manager, $this->submitter] as $user) {
            $this->actingAs($user)
                ->get('/divisi/'.$this->division->id.'/tahun/2026/salin/konfirmasi?from=2025')
                ->assertForbidden();

            $this->actingAs($user)
                ->post($this->copyUrl(), $this->validPayload('x'), ['Accept' => 'application/json'])
                ->assertForbidden();
        }

        $this->assert2026Intact();
    }

    private function copyUrl(): string
    {
        return '/divisi/'.$this->division->id.'/tahun/2026/salin';
    }

    private function year2026Id(): int
    {
        return AppraisalYear::where('division_id', $this->division->id)->where('year', 2026)->value('id');
    }

    private function assert2026Intact(): void
    {
        $yearId = $this->year2026Id();

        $this->assertSame(62, Kpi::where('year_id', $yearId)->count());
        $this->assertSame(744, KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $yearId))->count());
    }

    private function fetchToken(): string
    {
        $response = $this->actingAs($this->admin)
            ->get('/divisi/'.$this->division->id.'/tahun/2026/salin/konfirmasi?from=2025')
            ->assertOk();

        preg_match('/name="confirm_token" value="([^"]+)"/', $response->getContent(), $m);

        $this->assertNotEmpty($m, 'Token konfirmasi tidak ditemukan di halaman.');

        return $m[1];
    }

    private function validPayload(string $token, array $overrides = []): array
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

    private function makeUser(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' Gate',
            'username' => $role.'_gate',
            'email' => null,
            'role' => $role,
            'division_id' => $this->division->id,
            'password' => 'secret-123',
        ]);
    }
}
