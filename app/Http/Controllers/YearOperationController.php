<?php

namespace App\Http\Controllers;

use App\Models\AppraisalYear;
use App\Models\Division;
use App\Models\MasterChangeRequest;
use App\Models\User;
use App\Models\YearSnapshot;
use App\Services\YearCopyService;
use App\Services\YearSnapshotService;
use App\Support\YearImpact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class YearOperationController extends Controller
{
    public function confirmForm(Request $request, Division $division, int $year): View
    {
        $from = (int) $request->query('from', 0);

        $target = AppraisalYear::where('division_id', $division->id)->where('year', $year)->first();
        abort_if($target === null, 404);

        $source = AppraisalYear::where('division_id', $division->id)->where('year', $from)->first();
        abort_if($source === null, 404);

        $counts = YearImpact::counts($division, $year);

        $token = (string) Str::uuid();

        Cache::put('gs:confirm:'.$token, [
            'user_id' => $request->user()->id,
            'division_id' => $division->id,
            'year' => $year,
            'from' => $from,
            'op' => 'year_copy',
        ], now()->addMinutes(10));

        return view('divisions.copy_confirm', [
            'division' => $division,
            'year' => $year,
            'from' => $from,
            'counts' => $counts,
            'summary' => YearImpact::summary($counts, $from, $year),
            'confirm_token' => $token,
        ]);
    }

    public function confirmCopy(Request $request, Division $division, int $year): RedirectResponse
    {
        $target = AppraisalYear::where('division_id', $division->id)->where('year', $year)->first();

        if ($target === null) {
            return $this->copyNewYear($request, $division, $year);
        }

        $data = $request->validate([
            'from' => ['required', 'integer', 'min:2000', 'max:2100'],
            'confirm' => ['required', 'string', Rule::in(['SALIN '.$year])],
            'password' => ['required', 'current_password'],
            'ack' => ['required', 'accepted'],
            'confirm_token' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ], [
            'confirm.in' => 'Teks konfirmasi tidak tepat. Ketik persis "SALIN '.$year.'".',
            'ack.accepted' => 'Anda harus mencentang persetujuan penghapusan permanen.',
        ]);

        $stored = Cache::pull('gs:confirm:'.$data['confirm_token']);

        if (! $this->tokenValid($stored, $request->user()->id, $division->id, $year, (int) $data['from'])) {
            throw ValidationException::withMessages([
                'confirm_token' => 'Token konfirmasi tidak sah, kedaluwarsa, atau sudah terpakai.',
            ]);
        }

        $from = (int) $data['from'];

        $sourceExists = AppraisalYear::where('division_id', $division->id)->where('year', $from)->exists();

        if (! $sourceExists) {
            throw ValidationException::withMessages([
                'from' => "Tahun sumber {$from} tidak ada di divisi {$division->code}.",
            ]);
        }

        $user = $request->user();
        $counts = YearImpact::counts($division, $year);

        $hasDirector = User::where('role', 'director')
            ->where('division_id', $division->id)
            ->where('is_active', true)
            ->exists();

        if ($hasDirector) {
            MasterChangeRequest::create([
                'division_id' => $division->id,
                'year_id' => $target->id,
                'kpi_id' => null,
                'type' => 'year_copy',
                'payload' => [
                    'from' => $from,
                    'to' => $year,
                    'counts' => $counts,
                    'snapshot_id' => null,
                ],
                'reason' => $data['reason'],
                'status' => 'pending',
                'requested_by' => $user->id,
            ]);

            return redirect()->route('divisions.index')
                ->with('status', 'Permintaan salin master menunggu persetujuan direktur.');
        }

        app(YearCopyService::class)->copy($division, $from, $year, $user, true);

        return redirect()->route('divisions.index')
            ->with('status', "Master tahun {$from} disalin ke {$year}.");
    }

    public function restoreConfirmForm(Request $request, Division $division, YearSnapshot $snapshot): View
    {
        abort_if($snapshot->division_id !== $division->id, 404);

        $token = (string) Str::uuid();

        Cache::put('gs:confirm:'.$token, [
            'user_id' => $request->user()->id,
            'division_id' => $division->id,
            'snapshot_id' => $snapshot->id,
            'op' => 'year_restore',
        ], now()->addMinutes(10));

        return view('divisions.restore_confirm', [
            'division' => $division,
            'snapshot' => $snapshot,
            'confirm_token' => $token,
        ]);
    }

    public function restore(Request $request, Division $division, YearSnapshot $snapshot): RedirectResponse
    {
        abort_if($snapshot->division_id !== $division->id, 404);

        $year = $snapshot->year;

        $data = $request->validate([
            'confirm' => ['required', 'string', Rule::in(['PULIHKAN '.$year])],
            'password' => ['required', 'current_password'],
            'ack' => ['required', 'accepted'],
            'confirm_token' => ['required', 'string'],
        ], [
            'confirm.in' => 'Teks konfirmasi tidak tepat. Ketik persis "PULIHKAN '.$year.'".',
            'ack.accepted' => 'Anda harus mencentang persetujuan pemulihan.',
        ]);

        $stored = Cache::pull('gs:confirm:'.$data['confirm_token']);

        if (! $this->restoreTokenValid($stored, $request->user()->id, $division->id, $snapshot->id)) {
            throw ValidationException::withMessages([
                'confirm_token' => 'Token konfirmasi tidak sah, kedaluwarsa, atau sudah terpakai.',
            ]);
        }

        app(YearSnapshotService::class)->restore($snapshot, $request->user()->id);

        Log::info('year.restored', [
            'snapshot_id' => $snapshot->id,
            'division_id' => $division->id,
            'year' => $year,
            'by' => $request->user()->id,
        ]);

        return redirect()->route('divisions.index')
            ->with('status', "Tahun {$year} dipulihkan dari snapshot #{$snapshot->id}.");
    }

    private function copyNewYear(Request $request, Division $division, int $year): RedirectResponse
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

        app(YearCopyService::class)->copy($division, $from, $year, $request->user(), false);

        return redirect()->route('divisions.index')
            ->with('status', "Master tahun {$from} disalin ke {$year}.");
    }

    /**
     * @param  array<string, mixed>|null  $stored
     */
    private function tokenValid(?array $stored, int $userId, int $divisionId, int $year, int $from): bool
    {
        return is_array($stored)
            && ($stored['op'] ?? null) === 'year_copy'
            && (int) ($stored['user_id'] ?? 0) === $userId
            && (int) ($stored['division_id'] ?? 0) === $divisionId
            && (int) ($stored['year'] ?? 0) === $year
            && (int) ($stored['from'] ?? 0) === $from;
    }

    /**
     * @param  array<string, mixed>|null  $stored
     */
    private function restoreTokenValid(?array $stored, int $userId, int $divisionId, int $snapshotId): bool
    {
        return is_array($stored)
            && ($stored['op'] ?? null) === 'year_restore'
            && (int) ($stored['user_id'] ?? 0) === $userId
            && (int) ($stored['division_id'] ?? 0) === $divisionId
            && (int) ($stored['snapshot_id'] ?? 0) === $snapshotId;
    }
}
