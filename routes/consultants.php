<?php

use App\Http\Controllers\ConsultantRequestResponseController;
use Illuminate\Support\Facades\Route;

// Danışmanlık talebine üyenin cevabı: giriş zorunlu, yalnız talebin gönderildiği üye görebilir.
Route::middleware(['auth', 'throttle:30,1'])->group(function (): void {
    Route::get('/danismanlik-talebi/{consultantRequest:public_id}', [ConsultantRequestResponseController::class, 'show'])
        ->whereUuid('consultantRequest')->name('consultant-requests.show');
    Route::post('/danismanlik-talebi/{consultantRequest:public_id}/kabul', [ConsultantRequestResponseController::class, 'accept'])
        ->whereUuid('consultantRequest')->name('consultant-requests.accept');
    Route::post('/danismanlik-talebi/{consultantRequest:public_id}/ret', [ConsultantRequestResponseController::class, 'reject'])
        ->whereUuid('consultantRequest')->name('consultant-requests.reject');
});
