<?php

use App\Http\Controllers\Compensation\ExchangeRateController;
use App\Http\Controllers\Compensation\SalaryBandController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('compensation')->group(function () {
    Route::middleware('can:salaries.view')->group(function () {
        Route::get('bands', [SalaryBandController::class, 'index'])->name('bands.index');
        Route::get('bands/template', [SalaryBandController::class, 'template'])->name('bands.template');
        Route::get('rates', [ExchangeRateController::class, 'index'])->name('rates.index');
    });

    Route::middleware('can:bands.manage')->group(function () {
        Route::post('bands', [SalaryBandController::class, 'store'])->name('bands.store');
        Route::post('bands/upload', [SalaryBandController::class, 'upload'])->middleware('throttle:20,1')->name('bands.upload');
        Route::put('bands/{band}', [SalaryBandController::class, 'update'])->name('bands.update');
        Route::delete('bands/{band}', [SalaryBandController::class, 'destroy'])->name('bands.destroy');
        Route::post('rates', [ExchangeRateController::class, 'store'])->name('rates.store');
        Route::delete('rates/{rate}', [ExchangeRateController::class, 'destroy'])->name('rates.destroy');
    });
});
