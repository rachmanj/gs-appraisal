<?php

namespace App\Http\Controllers;

use App\Models\AppraisalYear;
use App\Models\Division;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DivisionController extends Controller
{
    public function index(): View
    {
        $divisions = Division::with([
            'appraisalYears' => fn ($q) => $q->withCount('kpis')->orderBy('year'),
        ])->orderBy('id')->get();

        return view('divisions.index', compact('divisions'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);

        $division = Division::create($data);

        Log::info('division.created', [
            'division_id' => $division->id,
            'by' => $request->user()->id,
        ]);

        return redirect()->route('divisions.index')->with('status', 'Divisi berhasil ditambahkan.');
    }

    public function edit(Division $division): View
    {
        return view('divisions.edit', compact('division'));
    }

    public function update(Request $request, Division $division): RedirectResponse
    {
        $data = $this->validatedData($request, $division);

        $division->update($data);

        Log::info('division.updated', [
            'division_id' => $division->id,
            'by' => $request->user()->id,
        ]);

        return redirect()->route('divisions.index')->with('status', 'Divisi berhasil diperbarui.');
    }

    public function destroy(Request $request, Division $division): RedirectResponse
    {
        if ($division->appraisalYears()->exists()) {
            return back()->withErrors([
                'division' => 'Divisi masih punya tahun appraisal; tidak bisa dihapus.',
            ]);
        }

        $divisionId = $division->id;
        $division->delete();

        Log::info('division.deleted', [
            'division_id' => $divisionId,
            'by' => $request->user()->id,
        ]);

        return redirect()->route('divisions.index')->with('status', 'Divisi berhasil dihapus.');
    }

    public function storeYear(Request $request, Division $division): RedirectResponse
    {
        $data = $request->validate([
            'year' => [
                'required', 'integer', 'min:2000', 'max:2100',
                Rule::unique('appraisal_years', 'year')->where(fn ($q) => $q->where('division_id', $division->id)),
            ],
        ], [
            'year.unique' => "Tahun {$request->input('year')} sudah ada di divisi ini.",
        ]);

        $year = AppraisalYear::create([
            'division_id' => $division->id,
            'year' => $data['year'],
            'status' => 'open',
            'bobot_dept' => 0.9,
            'bobot_audit' => 0.1,
        ]);

        Log::info('division.year_added', [
            'division_id' => $division->id,
            'year_id' => $year->id,
            'by' => $request->user()->id,
        ]);

        return redirect()->route('divisions.index')
            ->with('status', "Tahun {$data['year']} ditambahkan ke divisi {$division->code}.");
    }

    public function copyYear(Request $request, Division $division, int $year): RedirectResponse
    {
        $data = $request->validate([
            'from' => ['required', 'integer', 'min:2000', 'max:2100'],
        ]);

        $from = $data['from'];

        $sourceExists = AppraisalYear::where('division_id', $division->id)
            ->where('year', $from)
            ->exists();

        if (! $sourceExists) {
            return back()->withErrors([
                'from' => "Tahun sumber {$from} tidak ada di divisi {$division->code}.",
            ]);
        }

        $exitCode = Artisan::call('gs:copy-year', [
            'from' => $from,
            'to' => $year,
            '--division' => $division->code,
            '--force' => true,
        ]);

        if ($exitCode !== 0) {
            $output = trim((string) Artisan::output());

            return back()->withErrors([
                'from' => mb_substr($output, 0, 300),
            ]);
        }

        Log::info('division.year_copied', [
            'division_id' => $division->id,
            'from' => $from,
            'to' => $year,
            'by' => $request->user()->id,
        ]);

        return redirect()->route('divisions.index')
            ->with('status', "Master tahun {$from} disalin ke {$year}.");
    }

    private function validatedData(Request $request, ?Division $division = null): array
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code', ''))),
            'name' => trim((string) $request->input('name', '')),
            'hero_departments' => $this->parseDepartments((string) $request->input('hero_departments', '')),
        ]);

        return $request->validate([
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('divisions', 'code')->ignore($division)],
            'name' => ['required', 'string', 'max:100'],
            'hero_departments' => ['nullable', 'array'],
            'hero_departments.*' => ['string', 'max:100'],
        ]);
    }

    /**
     * @return list<string>
     */
    private function parseDepartments(string $text): array
    {
        $result = [];

        foreach (explode(',', $text) as $item) {
            $name = trim($item);

            if ($name === '') {
                continue;
            }

            if (in_array($name, $result, true)) {
                continue;
            }

            $result[] = $name;
        }

        return array_values($result);
    }
}
