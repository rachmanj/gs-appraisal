<?php

namespace App\Support;

use App\Models\AppraisalYear;
use App\Models\Kpi;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class DivisionScope
{
    public static function visibleYears(User $user): Builder
    {
        $query = AppraisalYear::query();

        if ($user->isAdmin()) {
            return $query;
        }

        if ($user->division_id !== null) {
            return $query->where('division_id', $user->division_id);
        }

        return $query->whereRaw('1=0');
    }

    public static function resolveYear(Request $request, int $year): AppraisalYear
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            $query = AppraisalYear::where('year', $year);

            if ($request->filled('division')) {
                $division = (string) $request->input('division');

                if (ctype_digit($division)) {
                    $query->where('division_id', (int) $division);
                } else {
                    $query->whereHas('division', fn ($q) => $q->where('code', $division));
                }
            }

            return $query->orderBy('division_id')->firstOrFail();
        }

        if ($user->division_id === null) {
            abort(403, 'Akun belum dihubungkan ke divisi');
        }

        $yearRow = AppraisalYear::where('year', $year)
            ->where('division_id', $user->division_id)
            ->first();

        if ($yearRow) {
            return $yearRow;
        }

        if (AppraisalYear::where('year', $year)->exists()) {
            abort(403);
        }

        abort(404);
    }

    public static function canAccessYear(?User $user, AppraisalYear $year): bool
    {
        if ($user && $user->isAdmin()) {
            return true;
        }

        return $user !== null
            && $user->division_id !== null
            && (int) $user->division_id === (int) $year->division_id;
    }

    public static function authorizeYear(?User $user, ?AppraisalYear $year): void
    {
        if ($year === null) {
            abort(404);
        }

        if (! self::canAccessYear($user, $year)) {
            abort(403);
        }
    }

    public static function authorizeKpi(?User $user, Kpi $kpi): void
    {
        self::authorizeYear($user, $kpi->year);
    }

    public static function visibleKpis(User $user): Builder
    {
        return Kpi::whereHas(
            'year',
            fn ($q) => $q->whereIn('id', self::visibleYears($user)->select('id'))
        );
    }

    public static function yearUrlParams(Request $request, AppraisalYear $year): array
    {
        $params = ['year' => $year->year];

        if ($request->user() && $request->user()->isAdmin()) {
            $params['division'] = $year->division_id;
        }

        return $params;
    }
}
