<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Filament\Portal\Resources\ListingResource;
use App\Models\Listing;
use App\Services\ListingLifecycleService;
use App\Services\MailEvents;
use App\Support\ListingTerm;
use Filament\Pages\Page;

class MailStatus extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-envelope';

    protected static ?string $navigationGroup = 'Sistem';

    protected static ?string $navigationLabel = 'Mail Durumu';

    protected static ?string $title = 'Mail Durumu';

    protected static ?string $slug = 'mail-durumu';

    protected static string $view = 'filament.pages.mail-status';

    public static function canAccess(): bool
    {
        return auth()->user()?->role === UserRole::SUPERVISOR;
    }

    protected function getViewData(): array
    {
        $events = MailEvents::recent(500);

        return [
            'enabled' => MailEvents::enabled(),
            'approvalEmail' => config('security.approval_email'),
            'events' => $events->take(100),
            'waiting' => $this->waiting($events),
        ];
    }

    /** Süre uyarısı gitmediği için korunan ilanlar ve nedenleri. */
    private function waiting($events): array
    {
        $service = app(ListingLifecycleService::class);

        return $service->nearingExpiry()->with(['user', 'eidsVerification'])->get()
            ->concat($service->expired()->with(['user', 'eidsVerification'])->get())
            ->map(function (Listing $listing) use ($service, $events): ?array {
                if (! $kind = $service->missingNotice($listing)) {
                    return null;
                }
                $last = $events->first(fn (array $e): bool => (int) ($e['listing_id'] ?? 0) === $listing->id);

                return [
                    'id' => $listing->id, 'title' => $listing->title, 'owner' => $listing->user?->name ?? '—',
                    'notice' => ListingLifecycleService::NOTICES[$kind],
                    'reason' => match (true) {
                        blank($listing->user?->email) => 'İlan sahibinin e-posta adresi yok',
                        ! MailEvents::enabled() => 'Site mail ayarı kapalı',
                        $last !== null && filled($last['error'] ?? null) => $last['error'],
                        default => 'Sırada; uyarılar her gece 03:10\'da gönderilir',
                    },
                    'state' => $listing->publication_status === 'approved' ? 'Yayında tutuluyor' : 'Yayında değil, silinmiyor',
                    'date' => ListingTerm::date($listing->expires_at),
                    'url' => ListingResource::getUrl('edit', ['record' => $listing], panel: 'admin'),
                ];
            })->filter()->values()->all();
    }
}
