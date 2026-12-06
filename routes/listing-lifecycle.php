<?php

use App\Http\Controllers\ListingRenewalController;
use Illuminate\Support\Facades\Route;

// New session-authenticated endpoints; existing mobile APIs and CSRF rules stay intact.
Route::middleware(['auth', 'throttle:30,1'])->group(function (): void {
    Route::get('/api/v1/listings/{listing}/lifecycle', [ListingRenewalController::class, 'show'])->name('listings.lifecycle');
    Route::post('/api/v1/listings/{listing}/renew', [ListingRenewalController::class, 'store'])->name('listings.renew');
});

// E-postadaki imzalı "İlanı Yenile" bağlantısı (giriş gerektirmez; bağlantı yalnız ilan sahibine gönderilir).
Route::get('/ilan-yenile/{listing}', [\App\Http\Controllers\ListingEmailRenewalController::class, 'show'])
    ->whereNumber('listing')->middleware(['signed', 'throttle:30,1'])->name('listings.renew.email');
Route::post('/ilan-yenile/{listing}', [\App\Http\Controllers\ListingEmailRenewalController::class, 'store'])
    ->whereNumber('listing')->middleware(['signed', 'throttle:10,1'])->name('listings.renew.email.store');
