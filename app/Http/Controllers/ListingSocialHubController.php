<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Listing;
use App\Services\SosyalMedyaHub;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** İlan sayfasındaki "Tüm platformlarda paylaş" düğmesi. Sadece yönetici (supervisor) kullanır. */
class ListingSocialHubController extends Controller
{
    public function share(Request $request, Listing $listing, SosyalMedyaHub $hub): JsonResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(Listing::query()->published()->whereKey($listing->getKey())->exists(), 404);

        $key = 'sosyal-medya-paylas:'.$request->user()->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return response()->json(['message' => 'Çok sık paylaşım denendi, bir dakika sonra tekrar deneyin.'], 429);
        }
        RateLimiter::hit($key, 60);

        return response()->json($hub->share($listing, $request->boolean('whatsapp', true)));
    }

    public function status(Request $request, int $id, SosyalMedyaHub $hub): JsonResponse
    {
        $this->authorizeAdmin($request);
        try {
            return response()->json($hub->status($id));
        } catch (Throwable $e) {
            return response()->json(['message' => 'Durum alınamadı.'], 502);
        }
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === UserRole::SUPERVISOR, 403);
    }
}
