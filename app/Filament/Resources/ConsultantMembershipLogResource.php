<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ConsultantMembershipLogResource\Pages;
use App\Models\ConsultantMembershipLog;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Kim, kimi, ne zaman: danışman atama/çıkarma/ayrılma kayıtları. Yalnız admin; değiştirilemez. */
class ConsultantMembershipLogResource extends Resource
{
    protected static ?string $model = ConsultantMembershipLog::class;

    protected static ?string $slug = 'consultant-logs';

    protected static ?string $navigationLabel = 'Danışman işlem kayıtları';

    protected static ?string $pluralModelLabel = 'Danışman işlem kayıtları';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('action')->label('İşlem')->badge()
                    ->formatStateUsing(fn (string $state): string => ConsultantMembershipLog::ACTIONS[$state] ?? $state),
                Tables\Columns\TextColumn::make('consultant_name')->label('Danışman')->searchable(),
                Tables\Columns\TextColumn::make('business_name')->label('İşletme')->placeholder('-'),
                Tables\Columns\TextColumn::make('actor_name')->label('İşlemi yapan')->placeholder('Sistem'),
                Tables\Columns\TextColumn::make('note')->label('Not')->wrap()->placeholder('-'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('action')->label('İşlem')->options(ConsultantMembershipLog::ACTIONS),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListConsultantMembershipLogs::route('/')];
    }
}
