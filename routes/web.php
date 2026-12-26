<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\DivisionController;
use App\Http\Controllers\EvidenceController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MatrixController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\SummaryController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\YearController;
use App\Http\Controllers\YearOperationController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login')->middleware('guest');
Route::post('/login', [LoginController::class, 'login'])->middleware(['guest', 'throttle:5,1']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware('auth');

Route::middleware('auth')->group(function () {
    Route::get('/', [HomeController::class, 'index'])->name('home');

    Route::get('/akun/kata-sandi', [AccountController::class, 'editPassword'])->name('account.password.edit');
    Route::put('/akun/kata-sandi', [AccountController::class, 'updatePassword'])->name('account.password.update');

    Route::get('/years/{year}/matriks', [MatrixController::class, 'show'])->name('matrix.index');
    Route::get('/years/{year}/ringkasan', [SummaryController::class, 'show'])->name('summary.show');
    Route::get('/years/{year}/cetak', [PrintController::class, 'cetak'])->name('print.pdf');
    Route::get('/years/{year}/ekspor', [ExportController::class, 'ekspor'])->name('export.xlsx');
    Route::get('/riwayat', [HistoryController::class, 'index'])->name('history.index');
    Route::get('/tim', [TeamController::class, 'index'])->name('team.index');
    Route::post('/tim/anggota', [TeamController::class, 'store'])->name('team.store');
    Route::post('/tim/anggota/{user}/nonaktifkan', [TeamController::class, 'deactivate'])->name('team.deactivate');
    Route::post('/tim/anggota/{user}/aktifkan', [TeamController::class, 'activate'])->name('team.activate');
    Route::get('/kpi/{kpi}/bulan/{month}', [MatrixController::class, 'edit'])->name('matrix.cell');
    Route::put('/kpi/{kpi}/bulan/{month}', [MatrixController::class, 'update'])->name('matrix.cell.update');
    Route::get('/kpi/{kpi}/tahunan', [MatrixController::class, 'editAnnual'])->name('matrix.annual');
    Route::put('/kpi/{kpi}/tahunan', [MatrixController::class, 'updateAnnual'])->name('matrix.annual.update');
    Route::post('/kpi/{kpi}/bulan/{month}/bukti', [EvidenceController::class, 'store'])->name('evidence.store');
    Route::delete('/bukti/{evidenceFile}', [EvidenceController::class, 'destroy'])->name('evidence.destroy');
    Route::get('/kpi/{kpi}/bulan/{month}/bukti', [MatrixController::class, 'evidence'])->name('matrix.cell.evidence');
    Route::get('/bukti/{evidenceFile}/lihat', [EvidenceController::class, 'show'])->name('evidence.show');

    Route::get('/years/{year}', [YearController::class, 'show'])->name('years.show');
    Route::get('/years/{year}/kpi/{kpi}/ajukan', [ApprovalController::class, 'createRequest'])->name('approval.request.create');
    Route::post('/years/{year}/kpi/{kpi}/ajukan', [ApprovalController::class, 'storeRequest'])->name('approval.request.store');
    Route::get('/persetujuan', [ApprovalController::class, 'index'])->name('approval.index');
    Route::post('/persetujuan/{masterChangeRequest}/setujui', [ApprovalController::class, 'approve'])->name('approval.approve');
    Route::post('/persetujuan/{masterChangeRequest}/tolak', [ApprovalController::class, 'reject'])->name('approval.reject');

    Route::middleware('admin')->group(function () {
        Route::get('/years/{year}/kpi/{kpi}/edit', [YearController::class, 'edit'])->name('kpi.edit');
        Route::put('/years/{year}/kpi/{kpi}', [YearController::class, 'update'])->name('kpi.update');
        Route::post('/years/{year}/archive/open', [YearController::class, 'openArchive'])->name('years.archive.open');
        Route::post('/years/{year}/archive/close', [YearController::class, 'closeArchive'])->name('years.archive.close');
        Route::post('/years/{year}/signatories', [SummaryController::class, 'storeSignatories'])->name('summary.signatories');

        Route::get('/divisi', [DivisionController::class, 'index'])->name('divisions.index');
        Route::post('/divisi', [DivisionController::class, 'store'])->name('divisions.store');
        Route::get('/divisi/{division}/edit', [DivisionController::class, 'edit'])->name('divisions.edit');
        Route::put('/divisi/{division}', [DivisionController::class, 'update'])->name('divisions.update');
        Route::delete('/divisi/{division}', [DivisionController::class, 'destroy'])->name('divisions.destroy');
        Route::get('/divisi/{division}/hapus/konfirmasi', [DivisionController::class, 'destroyConfirm'])->name('divisions.destroy.confirm');
        Route::post('/divisi/{division}/tahun', [DivisionController::class, 'storeYear'])->name('divisions.year.store');
        Route::get('/divisi/{division}/tahun/{year}/salin/konfirmasi', [YearOperationController::class, 'confirmForm'])->name('divisions.year.copy.confirm');
        Route::post('/divisi/{division}/tahun/{year}/salin', [YearOperationController::class, 'confirmCopy'])->name('divisions.year.copy');
        Route::get('/divisi/{division}/snapshot/{snapshot}/pulihkan/konfirmasi', [YearOperationController::class, 'restoreConfirmForm'])->name('divisions.snapshot.restore.confirm');
        Route::post('/divisi/{division}/snapshot/{snapshot}/pulihkan', [YearOperationController::class, 'restore'])->name('divisions.snapshot.restore');
    });
});
