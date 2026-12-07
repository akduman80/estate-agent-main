<?php

namespace App\Filament\Resources;

use App\Enums\AccountStatus;
use App\Enums\UserRole;
use App\Filament\Resources\AgentConsultantResource\Pages;
use App\Models\AgentConsultant;
use App\Models\User;
use App\Services\ConsultantMembershipService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Tek danışman listesi: Ziyade Emlak dahil bütün işletmelerin danışmanları.
 * Yalnız admin görür (supervisor, editör, işletme ve danışmanlar göremez; adres elle yazılsa da 403).
 */
class AgentConsultantResource extends Resource
{
    protected static ?string $model = AgentConsultant::class;

    protected static ?string $slug = 'agent-consultants';

    protected static ?string $navigationIcon = 'heroicon-o-link';

    protected static ?string $navigationLabel = 'Agent Danışmanları';

    protected static ?string $modelLabel = 'Danışman';

    protected static ?string $pluralModelLabel = 'Agent danışmanları';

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
        return static::canAccess();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Danışman bilgileri')->schema([
                Forms\Components\Grid::make(['default' => 1, 'md' => 2])->schema([
                    Forms\Components\TextInput::make('first_name')->label('Ad')->required()->maxLength(100),
                    Forms\Components\TextInput::make('last_name')->label('Soyad')->required()->maxLength(100),
                    Forms\Components\TextInput::make('title')->label('Unvan')->placeholder('Örn: Gayrimenkul Danışmanı')->maxLength(120),
                    Forms\Components\TextInput::make('phone')->label('Telefon')->tel()->required()->maxLength(24),
                    Forms\Components\TextInput::make('email')->label('E-posta (giriş adı)')->email()->required()->maxLength(255)
                        ->rule(fn (?AgentConsultant $record) => Rule::unique('users', 'email')->ignore($record?->consultant_id)),
                    Forms\Components\Placeholder::make('business')->label('Bağlı işletme')
                        ->content(fn (?AgentConsultant $record): string => $record?->agent?->businessDisplayName() ?? '-'),
                ]),
                Forms\Components\FileUpload::make('photo_path')->label('Fotoğraf')->image()->disk('public')->visibility('public')
                    ->directory('consultants')->imageEditor()->imageCropAspectRatio('1:1')->maxSize(4096),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('assigned_at', 'desc')
            ->columns([
                Tables\Columns\ImageColumn::make('consultant.photo_path')->label('Fotoğraf')->disk('public')->circular(),
                Tables\Columns\TextColumn::make('consultant.name')->label('Ad Soyad')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('consultant', fn (Builder $q) => $q
                        ->where(fn (Builder $q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))))
                    ->description(fn (AgentConsultant $record): ?string => $record->consultant?->title)
                    ->wrap(),
                Tables\Columns\TextColumn::make('consultant.phone')->label('Telefon'),
                Tables\Columns\TextColumn::make('business')->label('Bağlı işletme')
                    ->getStateUsing(fn (AgentConsultant $record): string => $record->agent?->businessDisplayName() ?? '-')->wrap(),
                Tables\Columns\TextColumn::make('consultant.account_status')->label('Durum')->badge()
                    ->formatStateUsing(fn ($state): string => $state === AccountStatus::ACTIVE ? 'Aktif' : 'Pasif')
                    ->color(fn ($state): string => $state === AccountStatus::ACTIVE ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('membership')->label('Üyelik')->badge()->color('warning')
                    ->getStateUsing(fn (AgentConsultant $record): ?string => $record->consultant?->hasNoMembership() ? 'Üyeliği yok' : null),
                Tables\Columns\TextColumn::make('assigned_at')->label('Bağlanma')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('agent_id')->label('İşletme')
                    ->options(fn (): array => static::businessFilterOptions())->searchable(),
                Tables\Filters\TernaryFilter::make('no_membership')->label('Üyeliği yok')
                    ->queries(
                        true: fn (Builder $q) => $q->whereHas('consultant', fn (Builder $c) => $c->whereNull('phone_verified_at')),
                        false: fn (Builder $q) => $q->whereHas('consultant', fn (Builder $c) => $c->whereNotNull('phone_verified_at')),
                    ),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\Action::make('toggleActive')
                        ->label(fn (AgentConsultant $record): string => $record->consultant?->isActive() ? 'Pasife al' : 'Aktifleştir')
                        ->icon('heroicon-o-pause-circle')->color('warning')->requiresConfirmation()
                        ->modalDescription('Pasif danışman giriş yapamaz; ilanlarda danışman yerine işletmenin iletişim bilgileri görünür.')
                        ->action(function (AgentConsultant $record): void {
                            $user = $record->consultant;
                            $user->forceFill(['account_status' => $user->isActive() ? AccountStatus::SUSPENDED : AccountStatus::ACTIVE])->save();
                            Notification::make()->success()->title($user->isActive() ? 'Danışman aktifleştirildi' : 'Danışman pasife alındı')->send();
                        }),
                    Tables\Actions\Action::make('transfer')->label('Başka işletmeye taşı')->icon('heroicon-o-arrows-right-left')
                        ->form([
                            Forms\Components\Select::make('business_id')->label('Yeni işletme')->required()->searchable()
                                ->options(fn (AgentConsultant $record): array => collect(ConsultantMembershipService::businessOptions())->except($record->agent_id)->all()),
                        ])
                        ->modalDescription('Danışmanın girdiği ilanlar eski işletmede kalır; yayın durumu, ilan numarası, EİDS bilgisi ve süresi değişmez.')
                        ->action(function (AgentConsultant $record, array $data): void {
                            app(ConsultantMembershipService::class)->directAssign(auth()->user(), $record->consultant, User::findOrFail($data['business_id']));
                            Notification::make()->success()->title('Danışman taşındı')->send();
                        }),
                    Tables\Actions\Action::make('remove')->label('İşletmeden çıkar')->icon('heroicon-o-user-minus')->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Hesap silinmez; üyelik Bireysel olur. Girdiği ilanlar işletmede kalır ve kişi bu ilanları artık yönetemez.')
                        ->action(function (AgentConsultant $record): void {
                            app(ConsultantMembershipService::class)->remove(auth()->user(), $record->consultant, $record->agent_id);
                            Notification::make()->success()->title('Danışman işletmeden çıkarıldı')->send();
                        }),
                ])->label('İşlemler')->icon('heroicon-m-ellipsis-horizontal')->iconButton(),
            ])
            ->bulkActions([]);
    }

    /** @return array<int, string> */
    public static function businessFilterOptions(): array
    {
        $options = ConsultantMembershipService::businessOptions();
        // Pasif işletmelere veya eski supervisor hesaplarına bağlı kayıtlar da filtrelenebilsin.
        User::query()->with('businessProfile')
            ->whereIn('id', AgentConsultant::query()->where('status', 'active')->select('agent_id'))
            ->whereNotIn('id', array_keys($options))
            ->get()
            ->each(function (User $user) use (&$options): void {
                $options[$user->id] = $user->businessDisplayName().' (#'.$user->id.')';
            });

        return $options;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAgentConsultants::route('/'),
            'edit' => Pages\EditAgentConsultant::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('status', 'active')
            ->whereHas('consultant', fn (Builder $q) => $q->where('role', UserRole::CONSULTANT->value))
            ->with(['agent.businessProfile', 'consultant']);
    }
}
