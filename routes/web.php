<?php

use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\GenerationController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/generate')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::redirect('dashboard', '/generate')->name('dashboard');

    Route::get('generate', [GenerationController::class, 'create'])->name('generate');
    Route::post('estimate', [GenerationController::class, 'estimate'])->middleware('throttle:120,1')->name('estimate');
    Route::post('generations', [GenerationController::class, 'store'])->middleware('throttle:20,1')->name('generations.store');
    Route::get('history', [GenerationController::class, 'index'])->name('history');
    Route::post('generations/{generation}/refresh', [GenerationController::class, 'refresh'])->name('generations.refresh');

    Route::post('credits', [CreditController::class, 'store'])->name('credits.store');
});

require __DIR__.'/settings.php';

Route::middleware(['auth', 'can:view-admin-report'])->group(function () {
    Route::get('admin/report', ReportController::class)->name('admin.report');
});
