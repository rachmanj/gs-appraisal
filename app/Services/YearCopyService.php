<?php

namespace App\Services;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\User;
use App\Support\YearImpact;
use Illuminate\Support\Facades\DB;

class YearCopyService
{
    /**
     * Hapus tahun tujuan (bila ada) + salin master dari tahun sumber.
     *
     * @return array{snapshot_id: ?int, counts: array<string, int>}
     */
    public function copy(Division $d, int $from, int $to, ?User $by, bool $tanpaDirektur): array
    {
        $source = AppraisalYear::where('division_id', $d->id)->where('year', $from)->first();

        if ($source === null) {
            throw new \InvalidArgumentException("Tahun sumber {$from} tidak ditemukan di divisi {$d->code}.");
        }

        if ($from === $to) {
            throw new \InvalidArgumentException('Tahun sumber dan tujuan tidak boleh sama.');
        }

        return DB::transaction(function () use ($d, $from, $to, $by, $tanpaDirektur, $source) {
            $target = AppraisalYear::where('division_id', $d->id)->where('year', $to)->first();

            $beforeCounts = YearImpact::counts($d, $to);

            $snapshotId = null;

            if ($target !== null) {
                $snapshot = app(YearSnapshotService::class)->capture($d, $target, $by?->id, $from);
                $snapshotId = $snapshot->id;

                AppraisalYear::where('division_id', $d->id)->where('year', $to)->delete();
            }

            $newYear = AppraisalYear::create([
                'division_id' => $d->id,
                'year' => $to,
                'status' => 'open',
                'manager_name' => $source->manager_name,
                'finance_director_name' => $source->finance_director_name,
                'operation_director_name' => $source->operation_director_name,
                'gm_operation_name' => $source->gm_operation_name,
                'bobot_dept' => $source->bobot_dept,
                'bobot_audit' => $source->bobot_audit,
            ]);

            $categoryMap = [];

            foreach ($source->categories()->orderBy('sort')->get() as $category) {
                $newCategory = KpiCategory::create([
                    'year_id' => $newYear->id,
                    'name' => $category->name,
                    'sort' => $category->sort,
                ]);

                $categoryMap[$category->id] = $newCategory->id;
            }

            foreach ($source->kpis()->orderBy('sort')->get() as $kpi) {
                Kpi::create([
                    'year_id' => $newYear->id,
                    'category_id' => $categoryMap[$kpi->category_id] ?? null,
                    'sort' => $kpi->sort,
                    'plan_activity' => $kpi->plan_activity,
                    'satuan' => $kpi->satuan,
                    'indikator' => $kpi->indikator,
                    'target_number' => $kpi->target_number,
                    'target_month' => $kpi->target_month,
                    'annual_realisasi' => null,
                    'is_annual' => $kpi->is_annual,
                    'is_active' => $kpi->is_active,
                ]);
            }

            $newValue = [
                'snapshot_id' => $snapshotId,
                'approved_by' => $by?->id,
                'counts' => $beforeCounts,
            ];

            if ($tanpaDirektur) {
                $newValue['tanpa_direktur'] = true;
            }

            ChangeLog::create([
                'year_id' => $newYear->id,
                'kpi_id' => null,
                'month' => null,
                'field' => 'year_copy',
                'old_value' => json_encode([
                    'summary' => YearImpact::summary($beforeCounts, $from, $to),
                    'counts' => $beforeCounts,
                ]),
                'new_value' => json_encode($newValue),
                'user_id' => $by?->id,
                'created_at' => now(),
            ]);

            return [
                'snapshot_id' => $snapshotId,
                'counts' => $beforeCounts,
            ];
        });
    }
}
