<?php

namespace App\Filament\Portal\Resources;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Filament\Portal\Resources\ConsultantResource\Pages;
use App\Models\Listing;
use App\Models\User;
use App\Services\ConsultantMembershipService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Emlak işletmesinin kendi danışmanları. İşletme yalnız kendi danışmanlarını görür ve çıkarabilir;
 * yeni danışmanı yalnız talep göndererek ekler. Eski "Ziyade Emlak Danışmanları" adresi
 * (supervisor/admin) admin panelindeki "Agent Danışmanları"na yönlendirilir.
 */
class ConsultantResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'consultants';

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Danışmanlar';

    protected static ?string $modelLabel = 'Danışman';

    protected static ?string $pluralModelLabel = 'Danışmanlar';

    /** Supervisor yalnız eski adresten yönlendirilmek için içeri alınır; menüde görmez, liste boştur. */
    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, [UserRole::AGENT, UserRole::SUPERVISOR], true);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::isBusiness();
    }

    public static function isBusiness(): bool
    {
        return auth()->user()?->role === UserRole::AGENT;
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
            ->query(static::consultantQuery())
            ->emptyStateHeading('Henüz danışmanınız yok')
            ->emptyStateDescription('"Danışman ekle" ile ad, soyad ve telefon girerek talep gönderebilirsiniz.')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Ad Soyad')->searchable(),
                Tables\Columns\TextColumn::make('phone')->label('Telefon'),
                Tables\Columns\TextColumn::make('account_status')->label('Durum')->badge()
                    ->formatStateUsing(fn ($state): string => $state === AccountStatus::ACTIVE ? 'Aktif' : 'Pasif')
                    ->color(fn ($state): string => $state === AccountStatus::ACTIVE ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('listings_count')->label('İlgilendiği ilan')
                    ->getStateUsing(fn (User $record): int => Listing::query()->where('user_id', auth()->id())
                        ->where(fn (Builder $q) => $q->where('assigned_consultant_id', $record->id)
                            ->orWhere(fn (Builder $q) => $q->whereNull('assigned_consultant_id')->where('created_by_id', $record->id)))
                        ->count()),
            ])
            ->actions([
                Tables\Actions\Action::make('removeConsultant')
                    ->label('İşletmeden çıkar')
                    ->icon('heroicon-o-user-minus')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Hesap silinmez; üyeliği Bireysel olur. Girdiği ilanlar işletmenizde kalır ve kişi bu ilanları artık yönetemez.')
                    ->action(function (User $record): void {
                        app(ConsultantMembershipService::class)->remove(auth()->user(), $record);
                        Notification::make()->success()->title('Danışman işletmenizden çıkarıldı')->send();
                    }),
            ]);
    }

    /** "Danışman ekle" formu: Ad, Soyad, Telefon. Sonuç ne olursa olsun aynı mesaj gösterilir. */
    public static function requestFormSchema(): array
    {
        return [
            Forms\Components\TextInput::make('first_name')->label('Ad')->required()->maxLength(100),
            Forms\Components\TextInput::make('last_name')->label('Soyad')->required()->maxLength(100),
            Forms\Components\TextInput::make('phone')->label('Telefon')->tel()->required()->maxLength(32)
                ->helperText('Üyenin sitede kayıtlı ve doğrulanmış cep telefonu.'),
        ];
    }

    public static function sendRequest(array $data): void
    {
        $message = app(ConsultantMembershipService::class)->sendRequest(auth()->user(), $data);
        Notification::make()->success()->title($message)->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListConsultants::route('/'),
            'edit' => Pages\EditConsultant::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return static::consultantQuery();
    }

    private static function consultantQuery(): Builder
    {
        $query = User::query()->where('role', UserRole::CONSULTANT);

        if (! static::isBusiness()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('consultantAssignments', fn (Builder $query) => $query
            ->where('agent_id', auth()->id())
            ->where('status', 'active'));
    }
}
