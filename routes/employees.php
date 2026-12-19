<?php

use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\OrganizationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::middleware('can:employees.view')->group(function () {
        Route::get('employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::get('employees/{employee}', [EmployeeController::class, 'show'])->name('employees.show');
        Route::get('organization', [OrganizationController::class, 'index'])->name('organization.index');
    });

    Route::middleware('can:employees.import')->group(function () {
        Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
        Route::get('imports/new', [ImportController::class, 'create'])->name('imports.create');
        Route::get('imports/template', [ImportController::class, 'template'])->name('imports.template');
        Route::get('imports/sample', [ImportController::class, 'sample'])->name('imports.sample');
        Route::post('imports', [ImportController::class, 'store'])->middleware('throttle:20,1')->name('imports.store');
        Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
        Route::put('imports/{import}/mapping', [ImportController::class, 'updateMapping'])->name('imports.mapping');
        Route::post('imports/{import}/commit', [ImportController::class, 'commit'])->name('imports.commit');
        Route::get('imports/{import}/errors', [ImportController::class, 'errors'])->name('imports.errors');
        Route::delete('imports/{import}', [ImportController::class, 'destroy'])->name('imports.destroy');
    });
});
