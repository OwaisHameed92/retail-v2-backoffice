<?php

use App\Http\Controllers\AgreementController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\TrialPageController;
use App\Http\Controllers\WebManifestController;
use Illuminate\Support\Facades\Route;

// No public landing page here (the marketing website has it): the root goes to the sign-in, or to the signed-in
// customer's portal / the signed-in admin's dashboard.
Route::get('/', HomeController::class)->name('home');

// Web app manifest (owner 2026-12-24): the portal can be installed on a phone like an app.
Route::get('manifest.webmanifest', WebManifestController::class)->name('manifest');

// Hosted trial request form (module 1.10): posts to the public API, until and alongside the marketing website.
Route::get('trial', TrialPageController::class)->name('trial');

// Legal pages (module 7.7), public: rendered from resources/legal/<page>.md.
Route::get('legal/{page}', LegalController::class)->name('legal')->whereIn('page', array_keys(LegalController::PAGES))->middleware('throttle:60,1');

// Customer agreement (owner 2026-12-13), public: opened from the emailed link (a random token, only its hash stored).
Route::prefix('agreement/{token}')->name('agreement.')->where(['token' => '[A-Za-z0-9]{20,128}'])->middleware('throttle:30,1')->group(function () {
    Route::get('/', [AgreementController::class, 'show'])->name('show');
    Route::post('/', [AgreementController::class, 'sign'])->name('sign')->middleware('throttle:10,1');
    Route::get('pdf', [AgreementController::class, 'pdf'])->name('pdf');
});

// The customer dashboard lives at /app (routes/app.php).

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
