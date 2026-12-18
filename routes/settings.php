<?php

use App\Http\Controllers\Settings\CompanyController;
use App\Http\Controllers\Settings\InvitationController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\UsersController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
});

// Company administration (Org Admin and others, by permission).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('settings/company', [CompanyController::class, 'edit'])
        ->middleware('can:company.manage')->name('company.edit');
    Route::patch('settings/company', [CompanyController::class, 'update'])
        ->middleware('can:company.manage')->name('company.update');

    Route::get('settings/users', [UsersController::class, 'index'])
        ->middleware('can:users.view')->name('users.index');
    Route::patch('settings/users/{user}/role', [UsersController::class, 'updateRole'])
        ->middleware('can:users.manage')->name('users.role.update');
    Route::patch('settings/users/{user}/status', [UsersController::class, 'updateStatus'])
        ->middleware('can:users.manage')->name('users.status.update');

    Route::post('settings/invitations', [InvitationController::class, 'store'])
        ->middleware(['can:users.invite', 'throttle:20,1'])->name('invitations.store');
    Route::delete('settings/invitations/{invitation}', [InvitationController::class, 'destroy'])
        ->middleware('can:users.invite')->name('invitations.destroy');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
