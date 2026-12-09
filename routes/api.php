<?php

use App\Http\Controllers\Api\V1\ListingsController;
use App\Http\Controllers\Api\V1\SreEventsController;
use App\Http\Controllers\Api\V1\TokenController;
use Illuminate\Support\Facades\Route;

/*
| Listings API v1 (Sprint 5.3). Partners approved by an agency get a client ID and secret,
| exchange them for a one-hour token, and call these routes with that token. Documented at
| /developers and in docs/api/openapi-v1.yaml.
*/
Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('oauth/token', TokenController::class)->middleware('throttle:30,1')->name('token');
    Route::post('partners/sre/events', SreEventsController::class)->middleware('throttle:600,1')->name('partners.sre.events');

    Route::middleware('api.client:listings:read')->group(function () {
        Route::get('listings', [ListingsController::class, 'index'])->name('listings.index');
        Route::get('listings/{listing}', [ListingsController::class, 'show'])->name('listings.show');
    });
    Route::get('changes', [ListingsController::class, 'changes'])->middleware('api.client:listings:changes')->name('changes');
    Route::post('listings/{listing}/portal-status', [ListingsController::class, 'portalStatus'])->middleware('api.client:listings:status')->name('listings.portal-status');
});
