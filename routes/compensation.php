<?php

use App\Http\Controllers\Compensation\ExchangeRateController;
use App\Http\Controllers\Compensation\RatingScaleController;
use App\Http\Controllers\Compensation\ReviewCycleController;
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

Route::middleware(['auth', 'verified', 'can:cycles.manage'])->prefix('compensation')->group(function () {
    Route::get('ratings', [RatingScaleController::class, 'index'])->name('ratings.index');
    Route::post('ratings', [RatingScaleController::class, 'store'])->name('ratings.store');
    Route::put('ratings/{rating}', [RatingScaleController::class, 'update'])->name('ratings.update');
    Route::post('ratings/{rating}/alias', [RatingScaleController::class, 'alias'])->name('ratings.alias');
    Route::post('ratings/{rating}/move', [RatingScaleController::class, 'move'])->name('ratings.move');
    Route::delete('ratings/{rating}', [RatingScaleController::class, 'destroy'])->name('ratings.destroy');

    Route::get('cycles', [ReviewCycleController::class, 'index'])->name('cycles.index');
    Route::post('cycles', [ReviewCycleController::class, 'store'])->name('cycles.store');
    Route::get('cycles/{cycle}', [ReviewCycleController::class, 'show'])->name('cycles.show');
    Route::put('cycles/{cycle}', [ReviewCycleController::class, 'update'])->name('cycles.update');
    Route::put('cycles/{cycle}/grid', [ReviewCycleController::class, 'saveGrid'])->name('cycles.grid');
    Route::put('cycles/{cycle}/budget', [ReviewCycleController::class, 'saveBudget'])->name('cycles.budget');
    Route::post('cycles/{cycle}/launch', [ReviewCycleController::class, 'launch'])->name('cycles.launch');
    Route::post('cycles/{cycle}/refresh', [ReviewCycleController::class, 'refresh'])->name('cycles.refresh');
    Route::delete('cycles/{cycle}', [ReviewCycleController::class, 'destroy'])->name('cycles.destroy');
});
