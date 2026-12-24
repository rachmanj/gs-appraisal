<?php

namespace App\Http\Controllers;

use App\Models\ChangeLog;
use App\Models\EvidenceFile;
use App\Models\Kpi;
use App\Support\DivisionScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class EvidenceController extends Controller
{
    public function show(Request $request, EvidenceFile $evidenceFile)
    {
        DivisionScope::authorizeYear($request->user(), $evidenceFile->kpi->year);

        abort_if($evidenceFile->deleted_at !== null, 404);

        $disk = Storage::disk('evidence');

        abort_unless($disk->exists($evidenceFile->stored_path), 404);

        return $disk->response($evidenceFile->stored_path, $evidenceFile->original_name, array_filter([
            'Content-Type' => $evidenceFile->mime,
            'X-Content-Type-Options' => 'nosniff',
        ]));
    }

    public function store(Request $request, Kpi $kpi, int $month): RedirectResponse
    {
        abort_if($month < 1 || $month > 12, 404);

        $year = $kpi->year;

        DivisionScope::authorizeYear($request->user(), $year);

        abort_if($year->isArchived(), 423);

        $request->validate([
            'bukti' => ['required', 'array'],
            'bukti.*' => ['file', 'mimes:jpg,jpeg,png,pdf,xls,xlsx', 'max:10240'],
        ], [
            'bukti.required' => 'Pilih minimal satu berkas bukti.',
            'bukti.array' => 'Format unggahan tidak dikenali. Dipilih ulang berkasnya.',
            'bukti.*.file' => 'Berkas gagal diunggah. Coba pilih ulang berkasnya.',
            'bukti.*.mimes' => 'Jenis berkas tidak didukung. Gunakan jpg, jpeg, png, pdf, xls, atau xlsx.',
            'bukti.*.max' => 'Ukuran berkas melebihi 10 MB.',
            'bukti.*.uploaded' => 'Berkas gagal diunggah — kemungkinan ukurannya melebihi batas server (10 MB).',
        ], ['bukti.*' => 'berkas']);

        $user = $request->user();

        foreach ($request->file('bukti') as $file) {
            $originalName = $file->getClientOriginalName();
            $directory = "{$year->year}/{$kpi->id}/{$month}";
            $storedPath = $file->store($directory, 'evidence');

            EvidenceFile::create([
                'kpi_id' => $kpi->id,
                'month' => $month,
                'original_name' => $originalName,
                'stored_path' => $storedPath,
                'mime' => $file->getClientMimeType(),
                'size' => $file->getSize(),
                'uploaded_by' => $user->id,
                'uploaded_at' => now(),
            ]);

            ChangeLog::create([
                'year_id' => $year->id,
                'kpi_id' => $kpi->id,
                'month' => $month,
                'field' => 'evidence_added',
                'old_value' => null,
                'new_value' => $originalName,
                'user_id' => $user->id,
                'created_at' => now(),
            ]);
        }

        return redirect()
            ->route('matrix.cell', [$kpi->id, $month])
            ->with('status', 'Bukti berhasil diunggah.');
    }

    public function destroy(Request $request, EvidenceFile $evidenceFile): RedirectResponse
    {
        $year = $evidenceFile->kpi->year;

        DivisionScope::authorizeYear($request->user(), $year);

        abort_if($year->isArchived(), 423);

        $user = $request->user();

        if ($evidenceFile->uploaded_by !== $user->id && ! $user->isAdmin()) {
            abort(403);
        }

        if ($evidenceFile->deleted_at === null) {
            $evidenceFile->update([
                'deleted_at' => now(),
                'deleted_by' => $user->id,
            ]);

            ChangeLog::create([
                'year_id' => $year->id,
                'kpi_id' => $evidenceFile->kpi_id,
                'month' => $evidenceFile->month,
                'field' => 'evidence_deleted',
                'old_value' => $evidenceFile->original_name,
                'new_value' => null,
                'user_id' => $user->id,
                'created_at' => now(),
            ]);
        }

        return redirect()
            ->route('matrix.cell', [$evidenceFile->kpi_id, $evidenceFile->month])
            ->with('status', 'Bukti dihapus.');
    }
}
