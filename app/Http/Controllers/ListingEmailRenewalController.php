<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Services\ListingLifecycleService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * E-postadaki imzalı "İlanı Yenile" bağlantısı. Yenileme mevcut süre sisteminin kurallarıyla
 * (kota, hesap onayı, mevcut EİDS yetkisi) ilan sahibi adına yapılır. GET isteği ilanı değiştirmez;
 * sayfa açılınca tarayıcı yenilemeyi tek adımda gönderir (e-posta tarayıcılarının bağlantıyı önceden
 * açması ilanı yenilemez).
 */
class ListingEmailRenewalController extends Controller
{
    public function show(Request $request, Listing $listing, ListingLifecycleService $service): View
    {
        $listing->load('user');

        return view('listings.renew', [
            'listing' => $listing,
            'canRenew' => $listing->user && $service->canRenew($listing, $listing->user),
            'action' => $request->fullUrl(),
            'renewed' => false,
            'error' => null,
        ]);
    }

    public function store(Request $request, Listing $listing, ListingLifecycleService $service): View
    {
        $listing->load('user');
        $error = null;
        try {
            abort_unless($listing->user, 404);
            $listing = $service->renew($listing, $listing->user);
        } catch (ValidationException $exception) {
            $error = collect($exception->errors())->flatten()->first() ?: 'İlan yenilenemedi.';
        }

        return view('listings.renew', [
            'listing' => $listing->refresh()->load('user'),
            'canRenew' => false,
            'action' => $request->fullUrl(),
            'renewed' => $error === null,
            'error' => $error,
        ]);
    }
}
