<?php

namespace App\Filament\Portal\Resources\ConsultantResource\Pages;

use App\Filament\Portal\Resources\ConsultantResource;
use Filament\Resources\Pages\EditRecord;

class EditConsultant extends EditRecord
{
    protected static string $resource = ConsultantResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['email'] = mb_strtolower(trim((string) $data['email']));
        $data['first_name'] = trim((string) $data['first_name']);
        $data['last_name'] = trim((string) $data['last_name']);
        $data['name'] = trim($data['first_name'].' '.$data['last_name']);

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return ConsultantResource::getUrl('index');
    }
}
