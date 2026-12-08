<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\EnquiryController as AdminEnquiryController;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\Agency\SwitchAgencyController;
use App\Http\Controllers\Areas\AgencyHomeController;
use App\Http\Controllers\Areas\AgentHomeController;
use App\Http\Controllers\Areas\BuyerHomeController;
use App\Http\Controllers\Areas\HomeController;
use App\Http\Controllers\Areas\SellerHomeController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\Platform\EnquiryController as PlatformEnquiryController;
use App\Http\Controllers\Platform\HomeController as PlatformHomeController;
use App\Http\Controllers\Platform\PageController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Soldly for agencies (platform domain). Storefront routing by host arrives in Sprint 1.2.
Route::get('/', PlatformHomeController::class)->name('home');
Route::controller(PageController::class)->group(function () {
    Route::get('about', 'about')->name('about');
    Route::get('help', 'help')->name('help');
    Route::get('contact', 'contact')->name('contact');
    Route::get('privacy', 'privacy')->name('legal.privacy');
    Route::get('terms', 'terms')->name('legal.terms');
    Route::get('collection-notice', 'collectionNotice')->name('legal.collection');
});
Route::get('demo', [PlatformEnquiryController::class, 'demo'])->name('demo');
Route::post('enquiries', [PlatformEnquiryController::class, 'store'])->middleware('throttle:public-forms')->name('enquiries.store');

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
    Route::get('pricing', [PricingController::class, 'index'])->name('pricing.index');
    Route::put('pricing/plans/{plan}', [PricingController::class, 'updatePlan'])->name('pricing.plans.update');
    Route::put('pricing/packages/{package}', [PricingController::class, 'updatePackage'])->name('pricing.packages.update');
    Route::put('pricing/savings', [PricingController::class, 'updateSavings'])->name('pricing.savings.update');
    Route::get('enquiries', [AdminEnquiryController::class, 'index'])->name('enquiries.index');
    Route::patch('enquiries/{enquiry}', [AdminEnquiryController::class, 'update'])->name('enquiries.update');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
