<?php

namespace App\Services;

use App\Models\AppraisalYear;
use App\Models\Kpi;

class KpiScoreCalculator
{
    public const RATING_LABELS = [
        'outstanding' => 'OUTSTANDING',
        'exceed' => 'EXCEED',
        'meet_expectation' => 'MEET EXPECTATION',
        'need_improvement' => 'NEED IMPROVEMENT',
        'failed' => 'FAILED',
    ];

    /**
     * F — realisasi tahunan per KPI.
     *
     * Kolom F Excel (`annual_realisasi`) adalah override: bila terisi, nilainya
     * menang atas hitungan bulanan. Bila null, F dihitung dari nilai bulanan.
     */
    public function annualRealization(Kpi $kpi): int|float|null
    {
        if ($kpi->annual_realisasi !== null) {
            return (float) $kpi->annual_realisasi;
        }

        $satuan = strtoupper(trim((string) $kpi->satuan));

        if ($satuan === 'MONTH') {
            $monthValues = $kpi->relationLoaded('monthValues')
                ? $kpi->monthValues
                : $kpi->monthValues()->get();

            $first = $monthValues
                ->whereNotNull('realisasi_month')
                ->sortBy('month')
                ->first();

            return $first ? (int) $first->realisasi_month : null;
        }

        $indikator = strtoupper(trim((string) $kpi->indikator));

        $values = $kpi->relationLoaded('monthValues')
            ? $kpi->monthValues
            : $kpi->monthValues()->get();

        $values = $values
            ->whereNotNull('realisasi')
            ->sortBy('month')
            ->map(fn ($value) => (float) $value->realisasi)
            ->values();

        if ($values->isNotEmpty()) {
            if ($indikator === 'A(-)' || $indikator === 'A(+)') {
                return $values->avg();
            }

            if ($indikator === 'S(-)' || $indikator === 'S(+)') {
                return $values->sum();
            }
        }

        return null;
    }

    /**
     * G — skor per KPI (cabang berurutan, menang yang pertama cocok).
     */
    public function kpiScore(Kpi $kpi): ?float
    {
        $F = $this->annualRealization($kpi);

        if ($F === null) {
            return null;
        }

        $satuan = strtoupper(trim((string) $kpi->satuan));
        $indikator = strtoupper(trim((string) $kpi->indikator));
        $E = $kpi->target_number !== null ? (float) $kpi->target_number : null;

        // 1. satuan = Day
        if ($satuan === 'DAY') {
            return $this->clamp(1.12 - $F / 10, 0.70, 1.05);
        }

        // 2. satuan = Month
        if ($satuan === 'MONTH') {
            return $this->clamp(1.12 - ($F - (int) $kpi->target_month) / 10, 0.70, 1.05);
        }

        // 3. S(-) & target = 0
        if ($indikator === 'S(-)' && $E === 0.0) {
            return $this->clamp(1.12 - $F / 5, 0.70, 1.05);
        }

        // 4. S(-) & target > 0
        if ($indikator === 'S(-)' && $E !== null && $E > 0) {
            return $this->clamp(1.12 - ($F - $E) / ($E * 0.1) * 4 * 0.1, 0.72, 1.05);
        }

        // 5. S(-) & satuan = RP & F terisi
        if ($indikator === 'S(-)' && $satuan === 'RP' && $F !== null) {
            return $this->clamp(1.05 - $F / 10000000 * 0.01, 0.72, 1.05);
        }

        // 6. indikator berakhiran +
        if (str_contains($indikator, '+')) {
            if ($E !== null && $E <= 100) {
                $multiplier = $E <= 4 ? (0.4 / $E) : 0.1;

                return $this->clamp(1.12 - ($E - $F) * $multiplier, 0.72, 1.05);
            }

            if ($E !== null && $E > 100) {
                return $this->clamp(1.05 - ($E - $F) / $E * 10, 0.72, 1.05);
            }

            return null;
        }

        // 7. indikator berakhiran −
        if (str_contains($indikator, '-')) {
            return $this->clamp(1.02 + ($E - $F) / 10, 0.72, 1.05);
        }

        // 8. plan_activity = BOTO / NPI / FF
        $plan = strtoupper(trim((string) $kpi->plan_activity));

        if (in_array($plan, ['BOTO', 'NPI', 'FF'], true)) {
            return $this->clamp(1.02 + ($E - $F) / $E * 0.4, 0.72, 1.05);
        }

        // 9. selain itu
        return null;
    }

    /**
     * Blok RESULT tahunan.
     *
     * @return array{dept_score: ?float, audit_score: ?float, final: ?float, rating: ?string, distribution: array<string, int>}
     */
    public function yearResult(AppraisalYear $year): array
    {
        $kpis = $year->kpis()
            ->where('is_active', true)
            ->with(['category', 'monthValues'])
            ->orderBy('sort')
            ->get();

        $deptScores = [];
        $auditScores = [];
        $allScores = [];

        foreach ($kpis as $kpi) {
            $score = $this->kpiScore($kpi);

            if ($score === null) {
                continue;
            }

            $allScores[] = $score;

            if ($kpi->category && $kpi->category->name === 'Audit Rating') {
                $auditScores[] = $score;
            } else {
                $deptScores[] = $score;
            }
        }

        $deptScore = $deptScores !== [] ? array_sum($deptScores) / count($deptScores) : null;
        $auditScore = $auditScores !== [] ? array_sum($auditScores) / count($auditScores) : null;

        $final = null;

        if ($deptScore !== null && $auditScore !== null) {
            $final = ((float) $year->bobot_dept) * $deptScore + ((float) $year->bobot_audit) * $auditScore;
        }

        $ratingBand = $this->band($final);

        $distribution = [
            'outstanding' => 0,
            'exceed' => 0,
            'meet_expectation' => 0,
            'need_improvement' => 0,
            'failed' => 0,
        ];

        foreach ($allScores as $score) {
            $band = $this->band($score);

            if ($band !== null) {
                $distribution[$band]++;
            }
        }

        return [
            'dept_score' => $deptScore,
            'audit_score' => $auditScore,
            'final' => $final,
            'rating' => $ratingBand !== null ? self::RATING_LABELS[$ratingBand] : null,
            'distribution' => $distribution,
        ];
    }

    /**
     * @return 'outstanding'|'exceed'|'meet_expectation'|'need_improvement'|'failed'|null
     */
    public function band(?float $score): ?string
    {
        if ($score === null) {
            return null;
        }

        if ($score >= 1.05) {
            return 'outstanding';
        }

        if ($score >= 0.99) {
            return 'exceed';
        }

        if ($score >= 0.88) {
            return 'meet_expectation';
        }

        if ($score >= 0.75) {
            return 'need_improvement';
        }

        return 'failed';
    }

    private function clamp(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }
}
