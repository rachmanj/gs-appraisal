<?php

namespace App\Http\Controllers;

use App\Models\AppraisalYear;
use App\Models\Division;
use App\Support\YearImpact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DivisionController extends Controller
{
    public function index(): View
    {
        $divisions = Division::with([
            'appraisalYears' => fn ($q) => $q->withCount('kpis')->orderBy('year'),
            'snapshots' => fn ($q) => $q->with('createdBy')->orderByDesc('created_at')->limit(10),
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

    public function destroyConfirm(Division $division): View
    {
        $counts = [
            'tahun' => 0,
            'kpis' => 0,
            'nilai' => 0,
            'bukti' => 0,
        ];

        foreach ($division->appraisalYears as $year) {
            $c = YearImpact::counts($division, $year->year);

            $counts['tahun']++;
            $counts['kpis'] += $c['kpis'];
            $counts['nilai'] += $c['nilai'];
            $counts['bukti'] += $c['bukti'];
        }

        $token = (string) Str::uuid();

        Cache::put('gs:confirm:'.$token, [
            'user_id' => auth()->id(),
            'division_id' => $division->id,
            'op' => 'division_delete',
        ], now()->addMinutes(10));

        return view('divisions.delete_confirm', [
            'division' => $division,
            'counts' => $counts,
            'hasYears' => $counts['tahun'] > 0,
            'confirm_token' => $token,
        ]);
    }

    public function destroy(Request $request, Division $division): RedirectResponse
    {
        if ($division->appraisalYears()->exists()) {
            return back()->withErrors([
                'division' => 'Divisi masih punya tahun appraisal; tidak bisa dihapus.',
            ]);
        }

        $data = $request->validate([
            'confirm' => ['required', 'string', Rule::in(['HAPUS '.$division->code])],
            'password' => ['required', 'current_password'],
            'ack' => ['required', 'accepted'],
            'confirm_token' => ['required', 'string'],
        ], [
            'confirm.in' => 'Teks konfirmasi tidak tepat. Ketik persis "HAPUS '.$division->code.'".',
            'ack.accepted' => 'Anda harus mencentang persetujuan penghapusan permanen.',
        ]);

        $stored = Cache::pull('gs:confirm:'.$data['confirm_token']);

        if (! $this->tokenValid($stored, $request->user()->id, $division->id)) {
            throw ValidationException::withMessages([
                'confirm_token' => 'Token konfirmasi tidak sah, kedaluwarsa, atau sudah terpakai.',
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

    /**
     * @param  array<string, mixed>|null  $stored
     */
    private function tokenValid(?array $stored, int $userId, int $divisionId): bool
    {
        return is_array($stored)
            && ($stored['op'] ?? null) === 'division_delete'
            && (int) ($stored['user_id'] ?? 0) === $userId
            && (int) ($stored['division_id'] ?? 0) === $divisionId;
    }
}
