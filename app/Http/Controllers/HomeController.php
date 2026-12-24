<?php

namespace App\Http\Controllers;

use App\Support\DivisionScope;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $years = DivisionScope::visibleYears($user)
            ->withCount('kpis')
            ->with('division')
            ->orderByDesc('year')
            ->get();

        $noDivision = ! $user->isAdmin() && $user->division_id === null;

        return view('home', compact('years', 'noDivision'));
    }
}
