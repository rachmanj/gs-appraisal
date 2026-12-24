<?php

namespace App\Http\Controllers;

use App\Models\ChangeLog;
use App\Models\User;
use App\Support\DivisionScope;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HistoryController extends Controller
{
    public const FIELDS = [
        'realisasi',
        'realisasi_month',
        'remarks',
        'evidence',
        'master',
        'year',
        'signatory',
    ];

    public function index(Request $request): View
    {
        $user = $request->user();

        $query = ChangeLog::query()
            ->with(['user', 'year', 'kpi'])
            ->whereHas('year', fn ($q) => $q->whereIn('id', DivisionScope::visibleYears($user)->select('id')))
            ->orderByDesc('created_at');

        if ($request->filled('year')) {
            $query->whereHas('year', fn ($q) => $q->where('year', $request->integer('year')));
        }

        if ($request->filled('kpi_id')) {
            $query->where('kpi_id', $request->integer('kpi_id'));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('field')) {
            $query->where('field', $request->string('field')->toString());
        }

        $perPageOptions = [10, 25, 50, 100];
        $perPage = $request->integer('per_page', 25);
        if (! in_array($perPage, $perPageOptions, true)) {
            $perPage = 25;
        }

        $logs = $query->paginate($perPage)->withQueryString();

        $years = DivisionScope::visibleYears($user)->orderBy('year')->get();
        $kpis = DivisionScope::visibleKpis($user)
            ->with('year')
            ->orderBy('year_id')
            ->orderBy('sort')
            ->get();
        $users = User::orderBy('username')->get();

        return view('history.index', compact('logs', 'years', 'kpis', 'users', 'perPage', 'perPageOptions'));
    }
}
