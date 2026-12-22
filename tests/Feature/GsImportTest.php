<?php

namespace Tests\Feature;

use App\Models\AppraisalYear;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GsImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_2025_populates_expected_counts(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $year = AppraisalYear::where('year', 2025)->first();

        $this->assertNotNull($year);
        $this->assertSame('archived', $year->status);
        $this->assertSame('ACC_IT', $year->division->code);
        $this->assertSame('RACHMAN YULIKISWANTO', $year->manager_name);
        $this->assertSame('M. REZA', $year->finance_director_name);
        $this->assertSame('AGUS TRIYANTO', $year->operation_director_name);
        $this->assertSame('ACHMAD FAONIZAN', $year->gm_operation_name);

        $this->assertSame(56, Kpi::where('year_id', $year->id)->count());
        $this->assertSame(5, KpiCategory::where('year_id', $year->id)->count());

        $distribution = KpiCategory::where('year_id', $year->id)
            ->withCount('kpis')
            ->orderBy('sort')
            ->pluck('kpis_count')
            ->all();

        $this->assertSame([27, 18, 7, 1, 3], $distribution);

        $this->assertSame(231, $this->countFilledRealisasi($year->id));
        $this->assertSame(210, $this->countMonths($year->id)->whereNotNull('legacy_evidence_text')->count());
        $this->assertSame(4, $this->countMonths($year->id)->whereNotNull('remarks')->count());
    }

    public function test_import_is_idempotent(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();
        $this->artisan('gs:import-2025')->assertSuccessful();

        $year = AppraisalYear::where('year', 2025)->first();

        $this->assertSame(56, Kpi::where('year_id', $year->id)->count());
        $this->assertSame(672, $this->countMonths($year->id)->count());
        $this->assertSame(231, $this->countFilledRealisasi($year->id));
    }

    private function countMonths(int $yearId)
    {
        return KpiMonthValue::whereHas('kpi', fn ($q) => $q->where('year_id', $yearId));
    }

    private function countFilledRealisasi(int $yearId): int
    {
        return $this->countMonths($yearId)
            ->where(function ($q) {
                $q->whereNotNull('realisasi')
                    ->orWhereNotNull('realisasi_month')
                    ->orWhereNotNull('raw_value');
            })
            ->count();
    }
}
