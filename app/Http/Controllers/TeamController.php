<?php

namespace App\Http\Controllers;

use App\Models\Division;
use App\Models\User;
use App\Services\HeroApiClient;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function __construct(private HeroApiClient $hero) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->isManager(), 403);

        $division = $this->resolveDivision($request, $user);

        if ($division === null) {
            return view('team.index', [
                'division' => null,
                'members' => collect(),
                'heroFailed' => true,
                'candidates' => [],
                'heroByNik' => [],
                'q' => '',
            ]);
        }

        $members = User::where('division_id', $division->id)->orderBy('name')->get();

        $hero = $this->hero->getEmployees();
        $heroFailed = $hero === [];

        $existingNiks = User::whereNotNull('nik')->pluck('nik')->all();
        $candidates = $this->hero->candidatesFor($division, $existingNiks);

        $q = trim((string) $request->input('q'));

        if ($q !== '') {
            $needle = mb_strtolower($q);

            $candidates = array_values(array_filter($candidates, function (array $candidate) use ($needle): bool {
                return str_contains(mb_strtolower((string) $candidate['name']), $needle)
                    || str_contains(mb_strtolower((string) $candidate['nik']), $needle);
            }));
        }

        $heroByNik = [];

        foreach ($hero as $row) {
            $heroByNik[$row['nik']] = $row;
        }

        return view('team.index', compact('division', 'members', 'heroFailed', 'candidates', 'heroByNik', 'q'));
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->isManager(), 403);

        $division = $this->resolveDivision($request, $user);

        if ($division === null) {
            abort(403, 'Belum ada divisi');
        }

        $data = $request->validate([
            'nik' => ['required', 'string', 'max:50'],
        ]);

        $nik = $data['nik'];

        $hero = $this->hero->getEmployees();

        if ($hero === []) {
            return back()->withErrors([
                'nik' => 'Daftar karyawan HERO tidak dapat dimuat, coba lagi nanti.',
            ])->withInput();
        }

        if (User::where('nik', $nik)->exists() || User::where('username', $nik)->exists()) {
            return back()->withErrors([
                'nik' => 'NIK sudah terdaftar.',
            ])->withInput();
        }

        $existingNiks = User::whereNotNull('nik')->pluck('nik')->all();
        $candidates = $this->hero->candidatesFor($division, $existingNiks);

        $candidate = collect($candidates)->firstWhere('nik', $nik);

        if ($candidate === null) {
            return back()->withErrors([
                'nik' => 'Karyawan bukan dari department divisi ini atau tidak aktif.',
            ])->withInput();
        }

        try {
            $member = User::create([
                'name' => (string) ($candidate['name'] !== '' ? $candidate['name'] : $nik),
                'username' => $nik,
                'nik' => $nik,
                'email' => $nik.'@arka.local',
                'role' => 'staff',
                'division_id' => $division->id,
                'password' => $nik,
                'is_active' => true,
            ]);
        } catch (QueryException $e) {
            return back()->withErrors([
                'nik' => 'NIK sudah terdaftar.',
            ])->withInput();
        }

        Log::info('team.member_added', [
            'user_id' => $member->id,
            'division_id' => $division->id,
            'by' => $user->id,
        ]);

        return redirect()
            ->route('team.index', $this->redirectParams($request, $division))
            ->with('status', 'Anggota tim berhasil ditambahkan.');
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        return $this->setActive($request, $user, false);
    }

    public function activate(Request $request, User $user): RedirectResponse
    {
        return $this->setActive($request, $user, true);
    }

    private function setActive(Request $request, User $target, bool $active): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isAdmin() || $actor->isManager(), 403);

        $division = $this->resolveDivision($request, $actor);

        if ($division === null) {
            abort(403, 'Belum ada divisi');
        }

        if ($actor->id === $target->id) {
            return back()->withErrors([
                'username' => 'Anda tidak dapat menonaktifkan akun sendiri.',
            ]);
        }

        if ((int) $target->division_id !== (int) $division->id) {
            abort(403);
        }

        $target->update(['is_active' => $active]);

        Log::info($active ? 'team.member_activated' : 'team.member_deactivated', [
            'user_id' => $target->id,
            'by' => $actor->id,
        ]);

        return redirect()
            ->route('team.index', $this->redirectParams($request, $division))
            ->with('status', $active ? 'Anggota tim diaktifkan kembali.' : 'Anggota tim dinonaktifkan.');
    }

    private function resolveDivision(Request $request, User $user): ?Division
    {
        if ($user->isManager()) {
            return $user->division;
        }

        $division = (string) $request->input('division');

        if ($division !== '') {
            $found = ctype_digit($division)
                ? Division::find((int) $division)
                : Division::where('code', $division)->first();

            if ($found !== null) {
                return $found;
            }
        }

        return Division::orderBy('id')->first();
    }

    private function redirectParams(Request $request, Division $division): array
    {
        if ($request->user() && $request->user()->isAdmin()) {
            return ['division' => $division->id];
        }

        return [];
    }
}
