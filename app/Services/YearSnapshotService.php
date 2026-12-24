<?php

namespace App\Services;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Division;
use App\Models\EvidenceFile;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use App\Models\MasterChangeRequest;
use App\Models\YearSnapshot;
use Illuminate\Support\Facades\DB;

class YearSnapshotService
{
    /**
     * Urutan hapus saat restore (anak -> induk).
     *
     * @var list<string>
     */
    private const DELETE_ORDER = [
        'change_logs',
        'evidence_files',
        'kpi_month_values',
        'kpis',
        'kpi_categories',
        'master_change_requests',
        'appraisal_years',
    ];

    /**
     * Urutan insert saat restore (induk -> anak).
     *
     * @var list<string>
     */
    private const INSERT_ORDER = [
        'appraisal_years',
        'kpi_categories',
        'kpis',
        'kpi_month_values',
        'evidence_files',
        'change_logs',
        'master_change_requests',
    ];

    public function capture(Division $d, AppraisalYear $year, ?int $userId, int $fromYear): YearSnapshot
    {
        $yearId = $year->id;
        $kpiIds = Kpi::where('year_id', $yearId)->pluck('id');

        $payload = [
            'appraisal_years' => AppraisalYear::where('id', $yearId)->get()
                ->map(fn ($m) => $m->getAttributes())->values()->all(),
            'kpi_categories' => KpiCategory::where('year_id', $yearId)->get()
                ->map(fn ($m) => $m->getAttributes())->values()->all(),
            'kpis' => Kpi::where('year_id', $yearId)->get()
                ->map(fn ($m) => $m->getAttributes())->values()->all(),
            'kpi_month_values' => KpiMonthValue::whereIn('kpi_id', $kpiIds)->get()
                ->map(fn ($m) => $m->getAttributes())->values()->all(),
            'evidence_files' => EvidenceFile::whereIn('kpi_id', $kpiIds)->get()
                ->map(fn ($m) => $m->getAttributes())->values()->all(),
            'change_logs' => ChangeLog::where('year_id', $yearId)->get()
                ->map(fn ($m) => $m->getAttributes())->values()->all(),
            'master_change_requests' => MasterChangeRequest::where('year_id', $yearId)->get()
                ->map(fn ($m) => $m->getAttributes())->values()->all(),
        ];

        $rowCounts = [];

        foreach ($payload as $table => $rows) {
            $rowCounts[$table] = count($rows);
        }

        return YearSnapshot::create([
            'division_id' => $d->id,
            'year' => $year->year,
            'source_year_id' => $yearId,
            'from_year' => $fromYear,
            'payload' => $payload,
            'row_counts' => $rowCounts,
            'created_by' => $userId,
        ]);
    }

    /**
     * Hapus baris tahun tujuan sekarang, lalu masukkan ulang semua baris dari payload.
     *
     * @return array<string, int>
     */
    public function restore(YearSnapshot $s, ?int $userId): array
    {
        return DB::transaction(function () use ($s, $userId) {
            $currentYear = AppraisalYear::where('division_id', $s->division_id)
                ->where('year', $s->year)
                ->first();

            $yearId = $currentYear?->id;

            if ($yearId !== null) {
                $kpiIds = Kpi::where('year_id', $yearId)->pluck('id');

                ChangeLog::where('year_id', $yearId)->delete();
                EvidenceFile::whereIn('kpi_id', $kpiIds)->delete();
                KpiMonthValue::whereIn('kpi_id', $kpiIds)->delete();
                Kpi::where('year_id', $yearId)->delete();
                KpiCategory::where('year_id', $yearId)->delete();
                MasterChangeRequest::where('year_id', $yearId)->delete();
                AppraisalYear::where('id', $yearId)->delete();
            }

            $payload = $s->payload;
            $counts = [];

            foreach (self::INSERT_ORDER as $table) {
                $rows = $payload[$table] ?? [];
                $counts[$table] = count($rows);

                foreach ($rows as $row) {
                    DB::table($table)->insert($row);
                }
            }

            $s->update([
                'restored_at' => now(),
                'restored_by' => $userId,
            ]);

            return $counts;
        });
    }
}
