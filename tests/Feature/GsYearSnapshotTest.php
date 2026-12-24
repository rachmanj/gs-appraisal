<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Division;
use App\Models\EvidenceFile;
use App\Models\Kpi;
use App\Models\KpiMonthValue;
use App\Models\MasterChangeRequest;
use App\Models\YearSnapshot;
use App\Services\YearCopyService;
use App\Services\YearSnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class GsYearSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private Division $division;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026])->assertSuccessful();
        $this->artisan('gs:import-year', ['year' => 2026, '--force' => true, '--confirm' => 2026])->assertSuccessful();

        $this->division = Division::where('code', 'ACC_IT')->firstOrFail();
    }

    public function test_snapshot_captures_all_year_rows(): void
    {
        $year2026 = $this->year2026();
        $kpiIds = Kpi::where('year_id', $year2026->id)->pluck('id');

        $snapshot = app(YearSnapshotService::class)->capture($this->division, $year2026, null, 2025);

        $this->assertSame(1, $snapshot->row_counts['appraisal_years']);
        $this->assertSame(62, $snapshot->row_counts['kpis']);
        $this->assertSame(5, $snapshot->row_counts['kpi_categories']);
        $this->assertSame(744, $snapshot->row_counts['kpi_month_values']);
        $this->assertSame(EvidenceFile::whereIn('kpi_id', $kpiIds)->count(), $snapshot->row_counts['evidence_files']);
        $this->assertSame(ChangeLog::where('year_id', $year2026->id)->count(), $snapshot->row_counts['change_logs']);
        $this->assertSame(MasterChangeRequest::where('year_id', $year2026->id)->count(), $snapshot->row_counts['master_change_requests']);

        $this->assertCount(62, $snapshot->payload['kpis']);
        $this->assertCount(744, $snapshot->payload['kpi_month_values']);
        $this->assertSame($year2026->id, $snapshot->source_year_id);
        $this->assertSame(2025, $snapshot->from_year);
    }

    public function test_restore_recreates_exact_rows_with_original_ids(): void
    {
        $year2026 = $this->year2026();
        $originalYearId = $year2026->id;
        $originalKpiIds = Kpi::where('year_id', $originalYearId)->orderBy('id')->pluck('id')->all();

        $snapshot = app(YearSnapshotService::class)->capture($this->division, $year2026, null, 2025);

        app(YearCopyService::class)->copy($this->division, 2025, 2026, null, false);

        $this->assertSame(56, Kpi::where('year_id', $this->year2026Id())->count());

        $counts = app(YearSnapshotService::class)->restore($snapshot, null);

        $restoredId = $this->year2026Id();
        $this->assertSame($originalYearId, $restoredId);
        $this->assertSame(62, Kpi::where('year_id', $restoredId)->count());
        $this->assertSame(744, KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $restoredId))->count());
        $this->assertSame($originalKpiIds, Kpi::where('year_id', $restoredId)->orderBy('id')->pluck('id')->all());

        $this->assertSame(62, $counts['kpis']);
        $this->assertNotNull($snapshot->fresh()->restored_at);
        $this->assertNull($snapshot->fresh()->restored_by);
    }

    public function test_restore_command_without_yes_exits_nonzero(): void
    {
        $snapshot = app(YearSnapshotService::class)->capture($this->division, $this->year2026(), null, 2025);

        $this->artisan('gs:restore-year', ['snapshot' => $snapshot->id])
            ->expectsOutputToContain('Gunakan --yes')
            ->assertFailed();
    }

    public function test_restore_command_with_yes_restores(): void
    {
        $snapshot = app(YearSnapshotService::class)->capture($this->division, $this->year2026(), null, 2025);

        app(YearCopyService::class)->copy($this->division, 2025, 2026, null, false);

        $this->artisan('gs:restore-year', ['snapshot' => $snapshot->id, '--yes' => true])
            ->assertSuccessful();

        $this->assertSame(62, Kpi::where('year_id', $this->year2026Id())->count());
    }

    public function test_failure_mid_copy_rolls_back_without_orphan_snapshot(): void
    {
        $year2026 = $this->year2026();
        $snapshotsBefore = YearSnapshot::count();

        Event::listen('eloquent.creating: '.Kpi::class, function () {
            throw new \RuntimeException('boom');
        });

        try {
            app(YearCopyService::class)->copy($this->division, 2025, 2026, null, false);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        } finally {
            Event::forget('eloquent.creating: '.Kpi::class);
        }

        $this->assertSame(62, Kpi::where('year_id', $year2026->id)->count());
        $this->assertSame(744, KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $year2026->id))->count());
        $this->assertSame($snapshotsBefore, YearSnapshot::count());
    }

    public function test_copy_year_cli_requires_confirm_when_forcing_existing_year(): void
    {
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026, '--force' => true, '--division' => 'ACC_IT'])
            ->assertFailed();

        $this->assertSame(62, Kpi::where('year_id', $this->year2026Id())->count());
    }

    public function test_copy_year_cli_dry_run_prints_impact_without_changes(): void
    {
        $yearId = $this->year2026Id();

        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026, '--force' => true, '--division' => 'ACC_IT', '--dry-run' => true])
            ->expectsOutputToContain('MENGHAPUS')
            ->assertSuccessful();

        $this->assertSame(62, Kpi::where('year_id', $yearId)->count());
    }

    public function test_copy_year_cli_with_confirm_succeeds(): void
    {
        $this->artisan('gs:copy-year', ['from' => 2025, 'to' => 2026, '--force' => true, '--division' => 'ACC_IT', '--confirm' => 2026])
            ->assertSuccessful();

        $this->assertSame(56, Kpi::where('year_id', $this->year2026Id())->count());
    }

    public function test_import_year_cli_force_requires_confirm_when_data_exists(): void
    {
        $this->artisan('gs:import-year', ['year' => 2026, '--force' => true])
            ->assertFailed();

        $this->assertSame(62, Kpi::where('year_id', $this->year2026Id())->count());
    }

    public function test_import_2025_fresh_requires_confirm_when_kpis_exist(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])
            ->assertFailed();

        $this->assertSame(56, Kpi::whereHas('year', fn ($q) => $q->where('year', 2025))->count());
    }

    private function year2026(): AppraisalYear
    {
        return AppraisalYear::where('division_id', $this->division->id)->where('year', 2026)->firstOrFail();
    }

    private function year2026Id(): int
    {
        return AppraisalYear::where('division_id', $this->division->id)->where('year', 2026)->value('id');
    }
}
