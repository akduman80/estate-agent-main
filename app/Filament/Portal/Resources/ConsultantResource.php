<?php

namespace App\Filament\Portal\Resources;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Filament\Portal\Resources\ConsultantResource\Pages;
use App\Models\AgentConsultant;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Emlak işletmeleri (agent) ve Ziyade Emlak (supervisor) için danışman yönetimi.
 * Agent davranışı değişmedi (en fazla 3 danışman, bağlantı kaldırma). Ziyade Emlak ayrıca
 * düzenleyebilir, pasife alabilir ve silebilir; danışman sayısı sınırsızdır.
 */
class ConsultantResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Danışmanlar';

    protected static ?string $modelLabel = 'Danışman';

    protected static ?string $pluralModelLabel = 'Danışmanlar';

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, [UserRole::AGENT, UserRole::SUPERVISOR], true);
    }

    public static function getNavigationLabel(): string
    {
        return static::isZiyade() ? 'Ziyade Emlak Danışmanları' : 'Danışmanlar';
    }

    public static function isZiyade(): bool
    {
        return auth()->user()?->role === UserRole::SUPERVISOR;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('first_name')->label('Ad')->required()->maxLength(100),
            Forms\Components\TextInput::make('last_name')->label('Soyad')->required()->maxLength(100),
            Forms\Components\TextInput::make('title')->label('Unvan')->placeholder('Örn: Gayrimenkul Danışmanı')->maxLength(120)
                ->visible(fn (): bool => static::isZiyade()),
            Forms\Components\TextInput::make('email')->label('E-posta (giriş adı)')->email()->required()->maxLength(255)
                ->rule(fn (?User $record) => Rule::unique('users', 'email')->ignore($record?->getKey())),
            Forms\Components\TextInput::make('phone')->label('Telefon (SMS giriş kodu bu numaraya gider)')->tel()->required()->maxLength(24),
            Forms\Components\FileUpload::make('photo_path')->label('Fotoğraf')->image()->disk('public')->visibility('public')
                ->directory('consultants')->imageEditor()->imageCropAspectRatio('1:1')->maxSize(4096)
                ->visible(fn (): bool => static::isZiyade()),
            Forms\Components\TextInput::make('password')
                ->label(fn (string $operation): string => $operation === 'create' ? 'Geçici şifre' : 'Yeni şifre (değiştirmek için doldurun)')
                ->password()->revealable()
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->rule(Password::min(10)->letters()->mixedCase()->numbers()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(static::consultantQuery())
            ->columns([
                Tables\Columns\ImageColumn::make('photo_path')->label('Fotoğraf')->disk('public')->circular()
                    ->visible(fn (): bool => static::isZiyade()),
                Tables\Columns\TextColumn::make('name')->label('Ad Soyad')->searchable()
                    ->description(fn (User $record): ?string => static::isZiyade() ? $record->title : null),
                Tables\Columns\TextColumn::make('email')->label('E-posta')->searchable(),
                Tables\Columns\TextColumn::make('phone')->label('Telefon'),
                Tables\Columns\TextColumn::make('account_status')->label('Durum')->badge()
                    ->formatStateUsing(fn ($state): string => $state === AccountStatus::ACTIVE ? 'Aktif' : 'Pasif')
                    ->color(fn ($state): string => $state === AccountStatus::ACTIVE ? 'success' : 'gray')
                    ->visible(fn (): bool => static::isZiyade()),
                Tables\Columns\TextColumn::make('listings_count')->label('İlan Sayısı')
                    ->getStateUsing(fn (User $record): int => static::isZiyade()
                        ? \App\Models\Listing::query()->where('assigned_consultant_id', $record->id)->count()
                        : $record->createdListings()->count()),
                Tables\Columns\TextColumn::make('created_at')->label('Eklenme')->dateTime('d.m.Y H:i'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->visible(fn (): bool => static::isZiyade()),
                Tables\Actions\Action::make('toggleActive')
                    ->label(fn (User $record): string => $record->isActive() ? 'Pasife al' : 'Aktifleştir')
                    ->icon(fn (User $record): string => $record->isActive() ? 'heroicon-o-pause-circle' : 'heroicon-o-play-circle')
                    ->color(fn (User $record): string => $record->isActive() ? 'warning' : 'success')
                    ->requiresConfirmation()
                    ->modalDescription(fn (User $record): string => $record->isActive()
                        ? 'Danışman giriş yapamaz; ilan sayfalarında danışman yerine 0530 360 77 69 gösterilir.'
                        : 'Danışman yeniden giriş yapabilir ve atandığı ilanlarda görünür.')
                    ->visible(fn (): bool => static::isZiyade())
                    ->action(function (User $record): void {
                        $record->forceFill(['account_status' => $record->isActive() ? AccountStatus::SUSPENDED : AccountStatus::ACTIVE])->save();
                        Notification::make()->success()->title($record->isActive() ? 'Danışman aktifleştirildi' : 'Danışman pasife alındı')->send();
                    }),
                Tables\Actions\DeleteAction::make()
                    ->label('Sil')
                    ->modalHeading('Danışman silinsin mi?')
                    ->modalDescription('Danışmanın hesabı silinir. Atandığı Ziyade Emlak ilanları silinmez; bu ilanlarda 0530 360 77 69 gösterilir.')
                    ->visible(fn (): bool => static::isZiyade()),
                Tables\Actions\Action::make('deactivate')
                    ->label('Bağlantıyı kaldır')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (): bool => ! static::isZiyade())
                    ->action(function (User $record): void {
                        AgentConsultant::query()
                            ->where('agent_id', auth()->id())
                            ->where('consultant_id', $record->id)
                            ->where('status', 'active')
                            ->update(['status' => 'revoked', 'revoked_at' => now()]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConsultants::route('/'),
            'create' => Pages\CreateConsultant::route('/create'),
            'edit' => Pages\EditConsultant::route('/{record}/edit'),
        ];
    }

    public static function canEdit($record): bool
    {
        return static::isZiyade();
    }

    public static function canDelete($record): bool
    {
        return static::isZiyade();
    }

    public static function getEloquentQuery(): Builder
    {
        return static::consultantQuery();
    }

    private static function consultantQuery(): Builder
    {
        if (static::isZiyade()) {
            return User::ziyadeConsultants();
        }

        return User::query()
            ->where('role', UserRole::CONSULTANT)
            ->whereHas('consultantAssignments', fn (Builder $query) => $query
                ->where('agent_id', auth()->id())
                ->where('status', 'active'));
    }
}
