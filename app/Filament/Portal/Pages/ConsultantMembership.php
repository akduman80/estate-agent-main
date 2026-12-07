<?php

namespace App\Filament\Portal\Pages;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\ConsultantMembershipService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** Danışmanın bağlı olduğu işletme ve "İşletmeden ayrıl" işlemi. */
class ConsultantMembership extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-building-office';

    protected static ?string $navigationLabel = 'İşletmem';

    protected static ?string $title = 'Bağlı olduğum işletme';

    protected static ?string $slug = 'isletmem';

    protected static string $view = 'filament.portal.pages.consultant-membership';

    public static function canAccess(): bool
    {
        return auth()->user()?->role === UserRole::CONSULTANT;
    }

    public function getBusiness(): ?User
    {
        return auth()->user()->activeBusiness();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('leave')
                ->label('İşletmeden ayrıl')
                ->color('danger')
                ->icon('heroicon-o-arrow-right-start-on-rectangle')
                ->requiresConfirmation()
                ->modalDescription('Üyeliğiniz Bireysel olur, hesabınız silinmez. İşletme adına girdiğiniz ilanlar işletmede kalır ve bu ilanları artık yönetemezsiniz. Daha önce bireysel verdiğiniz ilanlar sizde kalır.')
                ->visible(fn (): bool => $this->getBusiness() !== null)
                ->action(function (): void {
                    app(ConsultantMembershipService::class)->leave(auth()->user());
                    Notification::make()->success()->title('İşletmeden ayrıldınız')->send();
                    $this->redirect(Dashboard::getUrl(panel: 'portal'));
                }),
        ];
    }
}
