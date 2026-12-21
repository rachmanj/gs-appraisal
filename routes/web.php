<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\YearController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login')->middleware('guest');
Route::post('/login', [LoginController::class, 'login'])->middleware('guest');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware('auth');

Route::middleware('auth')->group(function () {
    Route::get('/', [HomeController::class, 'index'])->name('home');

    Route::middleware('admin')->group(function () {
        Route::get('/years/{year}', [YearController::class, 'show'])->name('years.show');
        Route::get('/years/{year}/kpi/{kpi}/edit', [YearController::class, 'edit'])->name('kpi.edit');
        Route::put('/years/{year}/kpi/{kpi}', [YearController::class, 'update'])->name('kpi.update');
        Route::post('/years/{year}/archive/open', [YearController::class, 'openArchive'])->name('years.archive.open');
        Route::post('/years/{year}/archive/close', [YearController::class, 'closeArchive'])->name('years.archive.close');
    });
});
