<?php

namespace App\Filament\Portal\Resources\ConsultantRequestResource\Pages;

use App\Filament\Portal\Resources\ConsultantRequestResource;
use App\Filament\Portal\Resources\ConsultantResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListConsultantRequests extends ListRecords
{
    protected static string $resource = ConsultantRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('requestConsultant')
                ->label('Danışman ekle')
                ->icon('heroicon-o-user-plus')
                ->modalHeading('Danışman ekle')
                ->modalDescription('Sitede Bireysel üyeliği olan kişinin bilgilerini girin. Bilgiler eşleşirse kişiye onay talebi gider. Talep 7 gün geçerlidir.')
                ->modalSubmitActionLabel('Talep gönder')
                ->form(ConsultantResource::requestFormSchema())
                ->action(fn (array $data) => ConsultantResource::sendRequest($data)),
        ];
    }
}
