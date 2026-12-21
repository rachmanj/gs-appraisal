<?php

namespace App\Http\Controllers;

use App\Models\AppraisalYear;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        $years = AppraisalYear::withCount('kpis')
            ->with('division')
            ->orderByDesc('year')
            ->get();

        return view('home', compact('years'));
    }
}
