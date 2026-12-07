<?php

namespace App\Filament\Resources\AgentConsultantResource\Pages;

use App\Filament\Resources\AgentConsultantResource;
use App\Models\AgentConsultant;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** Danışmanın kişi bilgileri (unvan, fotoğraf, iletişim) düzenlenir; bağlantı ve rol burada değişmez. */
class EditAgentConsultant extends EditRecord
{
    protected static string $resource = AgentConsultantResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var AgentConsultant $record */
        $record = $this->record;
        $user = $record->consultant;

        return $data + $user->only(['first_name', 'last_name', 'title', 'phone', 'email', 'photo_path']);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var AgentConsultant $record */
        $first = trim((string) $data['first_name']);
        $last = trim((string) $data['last_name']);
        $record->consultant->forceFill([
            'first_name' => $first,
            'last_name' => $last,
            'name' => trim($first.' '.$last),
            'title' => trim((string) ($data['title'] ?? '')) ?: null,
            'phone' => $data['phone'],
            'email' => mb_strtolower(trim((string) $data['email'])),
            'photo_path' => $data['photo_path'] ?? null,
        ])->save();

        return $record;
    }

    protected function getRedirectUrl(): string
    {
        return AgentConsultantResource::getUrl('index');
    }
}
