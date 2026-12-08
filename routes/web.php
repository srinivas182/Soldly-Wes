<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Agency\SwitchAgencyController;
use App\Http\Controllers\Areas\AgencyHomeController;
use App\Http\Controllers\Areas\AgentHomeController;
use App\Http\Controllers\Areas\BuyerHomeController;
use App\Http\Controllers\Areas\HomeController;
use App\Http\Controllers\Areas\SellerHomeController;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::get('health', HealthController::class)->name('health');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', HomeController::class)->name('dashboard');

    Route::post('agencies/{agency}/switch', SwitchAgencyController::class)->name('agencies.switch');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('seller', SellerHomeController::class)->middleware('area:seller')->name('seller.home');
    Route::get('buyer', BuyerHomeController::class)->middleware('area:buyer')->name('buyer.home');
    Route::get('agent', AgentHomeController::class)->middleware('area:agent')->name('agent.home');
    Route::get('agency', AgencyHomeController::class)->middleware('area:agency')->name('agency.home');
});

Route::middleware(['auth', 'verified', 'platform'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');
    Route::get('design-system', fn () => Inertia::render('admin/design-system'))->name('design-system');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
