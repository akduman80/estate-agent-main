<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Models\WhatsappStatusShare;
use App\Services\WhatsappStatusQueue;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;

class WhatsappStatus extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationGroup = 'Sistem';

    protected static ?string $title = 'WhatsApp Durum Kuyruğu';

    protected static string $view = 'filament.pages.whatsapp-status';

    public static function canAccess(): bool
    {
        return auth()->user()?->role === UserRole::SUPERVISOR;
    }

    public function markShared(int $id): void
    {
        abort_unless(static::canAccess(), 403);

        $updated = WhatsappStatusShare::query()->whereKey($id)->whereNull('shared_at')
            ->whereNotNull('scheduled_at')->update(['shared_at' => now()]);

        if ($updated) {
            Notification::make()->title('Paylaşım kaydedildi')->success()->send();
        }
    }

    public function returnToQueue(int $id): void
    {
        abort_unless(static::canAccess(), 403);

        WhatsappStatusShare::query()->whereKey($id)->whereNull('shared_at')
            ->where('scheduled_at', '<', CarbonImmutable::today(WhatsappStatusQueue::TIMEZONE)->utc())
            ->delete();
    }

    protected function getViewData(): array
    {
        $today = CarbonImmutable::today(WhatsappStatusQueue::TIMEZONE)->utc();
        $pending = WhatsappStatusShare::query()->whereNull('shared_at')
            ->whereHas('listing', fn (Builder $query) => $query->published())
            ->with('listing:id,title,slug');

        $shared = WhatsappStatusShare::query()->whereNotNull('scheduled_at')->whereNotNull('shared_at');

        return [
            'available' => app(WhatsappStatusQueue::class)->availableListings()->count(),
            'today' => (clone $pending)->where('scheduled_at', '>=', $today)
                ->orderBy('scheduled_at')->orderBy('position')->get(),
            'overdue' => $pending->where('scheduled_at', '<', $today)
                ->orderBy('scheduled_at')->orderBy('position')->get(),
            'sharedToday' => (clone $shared)->where('shared_at', '>=', $today)->count(),
            'sharedWeek' => (clone $shared)->where('shared_at', '>=', $today->subDays(6))->count(),
            'sharedMonth' => (clone $shared)->where('shared_at', '>=', $today->subDays(29))->count(),
        ];
    }
}
