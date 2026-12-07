<?php

namespace App\Filament\Resources\AgentConsultantResource\Pages;

use App\Filament\Resources\AgentConsultantResource;
use App\Filament\Resources\ConsultantMembershipLogResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListAgentConsultants extends ListRecords
{
    protected static string $resource = AgentConsultantResource::class;

    public function getSubheading(): ?string
    {
        return 'Danışman atamak için Üyeler bölümünde Bireysel üyeyi düzenleyip Üyelik türünü "Danışman" seçin.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('logs')->label('İşlem kayıtları')->icon('heroicon-o-clipboard-document-list')->color('gray')
                ->url(fn (): string => ConsultantMembershipLogResource::getUrl('index')),
        ];
    }
}
