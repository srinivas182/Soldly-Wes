<?php

use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\PhoneNotificationsController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\TwoFactorController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::redirect('settings', 'settings/profile');
    PhoneNotificationsController::routes(); // Sprint 15B.2
    SecurityController::routes(); // Sprint 62.2

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::delete('settings/saved-card', [ProfileController::class, 'removeCard'])->middleware('throttle:10,1')->name('profile.saved-card'); // Sprint 48.1

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update');

    Route::get('settings/two-factor', [TwoFactorController::class, 'edit'])->name('two-factor.edit');
    Route::middleware('password.confirm')->group(function () {
        Route::post('settings/two-factor', [TwoFactorController::class, 'store'])->name('two-factor.store');
        Route::delete('settings/two-factor', [TwoFactorController::class, 'destroy'])->name('two-factor.destroy');
        Route::post('settings/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('two-factor.recovery-codes');
    });
    Route::post('settings/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:6,1')->name('two-factor.confirm');

    // Soldly is light-only now (tester report, 18 Dec 2026); old links land on the profile page.
    Route::permanentRedirect('settings/appearance', '/settings/profile')->name('appearance');
});
