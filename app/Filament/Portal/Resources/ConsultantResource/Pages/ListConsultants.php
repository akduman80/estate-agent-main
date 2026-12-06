<?php

namespace App\Filament\Portal\Resources\ConsultantResource\Pages;

use App\Filament\Portal\Resources\ConsultantResource;
use App\Models\User;
use App\Services\AgentConsultantService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListConsultants extends ListRecords
{
    protected static string $resource = ConsultantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Danışman Ekle'),
            Actions\Action::make('promoteMember')
                ->label('Mevcut üyeyi danışman yap')
                ->icon('heroicon-o-user-plus')
                ->color('gray')
                ->visible(fn (): bool => ConsultantResource::isZiyade())
                ->modalHeading('Mevcut üyeyi Ziyade Emlak danışmanı yap')
                ->modalDescription('Üyenin e-posta, şifre ve telefonu aynen kalır; girişte SMS kodu kullanır. Yalnızca ilanı ve işletme kaydı olmayan aktif bireysel üyeler listelenir.')
                ->form([
                    Forms\Components\Select::make('member_id')
                        ->label('Üye')
                        ->options(fn (): array => AgentConsultantService::promotableMembers()->orderBy('name')->get()
                            ->mapWithKeys(fn (User $user): array => [$user->id => $user->name.' — '.$user->email])->all())
                        ->searchable()
                        ->required(),
                    Forms\Components\TextInput::make('title')->label('Unvan')->placeholder('Örn: Gayrimenkul Danışmanı')->maxLength(120),
                ])
                ->action(function (array $data): void {
                    $member = User::findOrFail($data['member_id']);
                    app(AgentConsultantService::class)->promoteMemberToZiyade(auth()->user(), $member, $data['title'] ?? null);
                    Notification::make()->success()->title($member->name.' Ziyade Emlak danışmanı yapıldı')->send();
                }),
        ];
    }
}
