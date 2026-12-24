<?php

namespace App\Support;

use App\Models\AppraisalYear;
use App\Models\ChangeLog;
use App\Models\Division;
use App\Models\EvidenceFile;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Models\KpiMonthValue;
use App\Models\MasterChangeRequest;

class YearImpact
{
    /**
     * Jumlah baris yang akan terdampak bila tahun tujuan dihapus.
     *
     * @return array{kpis: int, kategori: int, nilai: int, bukti: int, riwayat: int, mcr: int}
     */
    public static function counts(Division $d, int $year): array
    {
        $yearRow = AppraisalYear::where('division_id', $d->id)->where('year', $year)->first();
        $yearId = $yearRow?->id;

        if ($yearId === null) {
            return [
                'kpis' => 0,
                'kategori' => 0,
                'nilai' => 0,
                'bukti' => 0,
                'riwayat' => 0,
                'mcr' => 0,
            ];
        }

        $kpiIds = Kpi::where('year_id', $yearId)->pluck('id');

        return [
            'kpis' => Kpi::where('year_id', $yearId)->count(),
            'kategori' => KpiCategory::where('year_id', $yearId)->count(),
            'nilai' => KpiMonthValue::whereIn('kpi_id', $kpiIds)->count(),
            'bukti' => EvidenceFile::whereIn('kpi_id', $kpiIds)->count(),
            'riwayat' => ChangeLog::where('year_id', $yearId)->count(),
            'mcr' => MasterChangeRequest::where('year_id', $yearId)->count(),
        ];
    }

    /**
     * @param  array{kpis: int, kategori: int, nilai: int, bukti: int, riwayat: int, mcr: int}  $counts
     */
    public static function summary(array $counts, int $from, int $to): string
    {
        return 'Akan MENGHAPUS tahun '.$to.': '
            .($counts['kpis'] ?? 0).' KPI, '
            .($counts['kategori'] ?? 0).' kategori, '
            .($counts['nilai'] ?? 0).' nilai bulan, '
            .($counts['bukti'] ?? 0).' bukti, '
            .($counts['riwayat'] ?? 0).' riwayat perubahan, '
            .'lalu menyalin master '.$from.'.';
    }

    public static function hasData(Division $d, int $year): bool
    {
        $counts = self::counts($d, $year);

        return $counts['kpis'] > 0 || $counts['nilai'] > 0;
    }
}
