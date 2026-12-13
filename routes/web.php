<?php

use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\GenerationImageController;
use App\Http\Controllers\ReferenceUploadController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/generate')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('dashboard', '/generate')->name('dashboard');

    Route::get('generate', [GenerationController::class, 'create'])->name('generate');
    Route::post('estimate', [GenerationController::class, 'estimate'])->middleware('throttle:estimate')->name('estimate');
    Route::post('generations', [GenerationController::class, 'store'])->middleware('throttle:generate')->name('generations.store');
    Route::get('history', [GenerationController::class, 'index'])->name('history');
    Route::get('generations/{generation}/image', GenerationImageController::class)->name('generations.image');
    Route::post('generations/{generation}/refresh', [GenerationController::class, 'refresh'])->middleware('throttle:refresh')->name('generations.refresh');

    Route::post('reference-images', [ReferenceUploadController::class, 'store'])->middleware('throttle:uploads')->name('reference-images.store');
    Route::delete('reference-images/{uuid}', [ReferenceUploadController::class, 'destroy'])->middleware('throttle:uploads')->name('reference-images.destroy');

    Route::post('credits', [CreditController::class, 'store'])->middleware('throttle:credits')->name('credits.store');
});

Route::middleware(['auth', 'verified', 'can:view-admin-report'])->group(function () {
    Route::get('admin/report', ReportController::class)->name('admin.report');
});

require __DIR__.'/settings.php';
