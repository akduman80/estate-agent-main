<?php

namespace App\Filament\Portal\Resources\ConsultantResource\Pages;

use App\Enums\UserRole;
use App\Filament\Portal\Resources\ConsultantRequestResource;
use App\Filament\Portal\Resources\ConsultantResource;
use App\Filament\Resources\AgentConsultantResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;

class ListConsultants extends ListRecords
{
    protected static string $resource = ConsultantResource::class;

    public function mount(): void
    {
        // Eski "Ziyade Emlak Danışmanları" adresi: tek listeye yönlendir (yalnız admin açabilir).
        if (auth()->user()?->role === UserRole::SUPERVISOR) {
            throw new HttpResponseException(new RedirectResponse(AgentConsultantResource::getUrl('index', panel: 'admin')));
        }

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('requestConsultant')
                ->label('Danışman ekle')
                ->icon('heroicon-o-user-plus')
                ->modalHeading('Danışman ekle')
                ->modalDescription('Sitede Bireysel üyeliği olan kişinin bilgilerini girin. Bilgiler eşleşirse kişiye onay talebi gider; kabul ederse danışmanınız olur. Talep 7 gün geçerlidir.')
                ->modalSubmitActionLabel('Talep gönder')
                ->form(ConsultantResource::requestFormSchema())
                ->action(fn (array $data) => ConsultantResource::sendRequest($data)),
            Actions\Action::make('requests')
                ->label('Danışman talepleri')
                ->color('gray')
                ->icon('heroicon-o-inbox-arrow-down')
                ->url(fn (): string => ConsultantRequestResource::getUrl('index')),
        ];
    }
}
