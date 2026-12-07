<?php

namespace App\Filament\Portal\Resources;

use App\Enums\UserRole;
use App\Filament\Portal\Resources\ConsultantRequestResource\Pages;
use App\Models\ConsultantRequest;
use App\Services\ConsultantMembershipService;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * İşletmenin gönderdiği danışmanlık talepleri. Eşleşen ve eşleşmeyen talepler aynı görünür:
 * yalnız işletmenin yazdığı bilgiler ve durum. Eşleşen üyenin hiçbir bilgisi gösterilmez.
 */
class ConsultantRequestResource extends Resource
{
    protected static ?string $model = ConsultantRequest::class;

    protected static ?string $slug = 'consultant-requests';

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationLabel = 'Danışman talepleri';

    protected static ?string $modelLabel = 'Danışman talebi';

    protected static ?string $pluralModelLabel = 'Danışman talepleri';

    public static function canAccess(): bool
    {
        return auth()->user()?->role === UserRole::AGENT;
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Gönderilmiş talep yok')
            ->columns([
                Tables\Columns\TextColumn::make('first_name')->label('Ad'),
                Tables\Columns\TextColumn::make('last_name')->label('Soyad'),
                Tables\Columns\TextColumn::make('phone')->label('Telefon'),
                Tables\Columns\TextColumn::make('status')->label('Durum')->badge()
                    ->getStateUsing(fn (ConsultantRequest $record): string => $record->statusLabel())
                    ->color(fn (ConsultantRequest $record): string => match ($record->effectiveStatus()) {
                        ConsultantRequest::PENDING => 'warning',
                        ConsultantRequest::ACCEPTED => 'success',
                        ConsultantRequest::REJECTED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('created_at')->label('Gönderilme')->dateTime('d.m.Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('expires_at')->label('Son geçerlilik')->dateTime('d.m.Y H:i'),
            ])
            ->actions([
                Tables\Actions\Action::make('cancel')->label('İptal et')->icon('heroicon-o-x-circle')->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (ConsultantRequest $record): bool => $record->isOpen())
                    ->action(function (ConsultantRequest $record): void {
                        app(ConsultantMembershipService::class)->cancelRequest(auth()->user(), $record);
                        Notification::make()->success()->title('Talep iptal edildi')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListConsultantRequests::route('/')];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('business_id', auth()->id() ?? 0);
    }
}
