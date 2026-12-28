<?php

namespace App\Filament\Portal\Resources;

use App\Enums\UserRole;
use App\Filament\Portal\Resources\ListingResource\Pages;
use App\Filament\Portal\Resources\ListingResource\Schemas\ListingFormSchema;
use App\Models\Listing;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\ListingPublicationService;
use App\Services\ListingQuotaService;
use App\Services\ListingLifecycleService;
use App\Support\ListingDecimal;
use App\Support\ListingTerm;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListingResource extends Resource
{
    protected static ?string $model = Listing::class;

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    // --- TÜRKÇE ETİKET YÖNETİMİ ---
    protected static ?string $modelLabel = 'İlan';

    protected static ?string $pluralModelLabel = 'İlanlar';

    protected static ?string $navigationLabel = 'İlanlar';

    protected static ?string $breadcrumb = 'İlanlar';

    public static function form(Form $form): Form
    {
        return $form->schema(ListingFormSchema::make());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('İlan Başlığı')
                    ->searchable()
                    ->limit(34)
                    ->wrap()
                    ->width('320px')
                    ->extraCellAttributes(['style' => 'max-width: 320px; overflow-wrap: anywhere;']),
                Tables\Columns\TextColumn::make('price')
                    ->label('Fiyat')
                    ->formatStateUsing(fn ($state): string => ListingDecimal::format($state).' TL')
                    ->sortable()
                    ->width('130px')
                    ->grow(false),
                Tables\Columns\TextColumn::make('eids_document_no')
                    ->label('Taşınmaz No')
                    ->width('110px')
                    ->grow(false),
                Tables\Columns\TextColumn::make('source_label')
                    ->label('Kaynak')
                    ->badge()
                    ->width('120px')
                    ->grow(false),
                Tables\Columns\TextColumn::make('publication_status')
                    ->label('Yayın Durumu')->badge()
                    ->width('140px')
                    ->grow(false)
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'approved' => 'Yayında',
                        'pending_approval' => 'Yönetici Onayında',
                        'rejected' => 'Reddedildi',
                        'expired' => 'Süresi doldu',
                        'eids_expired' => 'EİDS süresi doldu',
                        'unpublished', 'closed' => 'Yayında değil',
                        default => 'Taslak',
                    }),
                Tables\Columns\TextColumn::make('visitor_count')
                    ->label('Görüntülenme')
                    ->getStateUsing(fn (Listing $record): int => SiteVisit::query()
                        ->where('route_name', 'listings.show')
                        ->where('path', '/ilan/'.$record->slug)
                        ->distinct('visitor_hash')
                        ->count('visitor_hash'))
                    ->alignCenter()
                    ->width('120px')
                    ->grow(false),
                Tables\Columns\TextColumn::make('eids_status')
                    ->label('EİDS')
                    ->badge()
                    ->width('120px')
                    ->grow(false)
                    ->formatStateUsing(fn (string $state, Listing $record): string => $record->eids_exempt ? 'Muaf (Tapusuz)' : match ($state) {
                        'verified' => 'Doğrulandı',
                        'rejected' => 'Reddedildi',
                        default => 'Beklemede',
                    })
                    ->color(fn (string $state, Listing $record): string => $record->eids_exempt ? 'info' : match ($state) {
                        'verified' => 'success',
                        'rejected' => 'danger',
                        default => 'warning',
                    }),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Tarih')
                    ->dateTime('d.m.Y H:i')
                    ->width('155px')
                    ->grow(false),
                Tables\Columns\TextColumn::make('lifecycle_remaining')
                    ->label('İlan süresi')
                    ->getStateUsing(function (Listing $record): string {
                        $service = app(ListingLifecycleService::class);
                        if ($service->isExempt($record)) return 'Süresiz';
                        if ($record->expired_at && $record->publication_status === 'expired') {
                            return $service->graceDays($record).' gün içinde yenilenmezse silinecek';
                        }
                        if ($record->publication_status !== 'approved' || ! $record->is_active) return '—';
                        return $record->expires_at ? 'Kalan süre: '.$service->remainingDays($record).' gün' : '—';
                    })
                    // Yayın ve bitiş tarihi; 5 gün ve altı turuncu, süresi dolmuş kırmızı.
                    ->description(fn (Listing $record): string => static::termDates($record))
                    ->badge()
                    ->color(fn (Listing $record): string => ListingTerm::color(ListingTerm::for($record)['tone']))
                    ->wrap(),
            ])
            ->filters([])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('renew')
                        ->label(fn (Listing $record): string => $record->expired_at ? 'Tekrar Yayınla' : 'Yenile')
                        ->icon('heroicon-o-arrow-path')
                        ->requiresConfirmation()
                        ->modalHeading('İlan süresi yenilensin mi?')
                        ->modalDescription('Geçerli yayın yetkisi korunarak ilanınız bugünden itibaren 30 gün yayında kalır.')
                        ->visible(fn (Listing $record): bool => app(ListingLifecycleService::class)->canRenew($record, auth()->user()))
                        ->action(function (Listing $record): void {
                            try {
                                app(ListingLifecycleService::class)->renew($record, auth()->user());
                                Notification::make()->success()->title('İlan 30 gün için yenilendi')->send();
                            } catch (\Illuminate\Validation\ValidationException $error) {
                                Notification::make()->danger()->title('İlan yenilenemedi')->body(collect($error->errors())->flatten()->implode(' '))->send();
                            }
                        }),
                    Tables\Actions\Action::make('eidsRepublish')
                        ->label('EİDS\'ten kontrol et ve yayınla')->icon('heroicon-o-shield-check')->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Yetki EİDS\'ten yeniden sorulsun mu?')
                        ->modalDescription('Yetki yenilenmişse ilan yeniden yayına alınır. Yenilenmemişse ilan kapalı kalır, silinmez.')
                        ->visible(fn (Listing $record): bool => app(\App\Services\EidsExpiryService::class)->canRepublish($record, auth()->user()))
                        ->action(function (Listing $record): void {
                            try {
                                app(\App\Services\EidsExpiryService::class)->republish($record, auth()->user());
                                Notification::make()->success()->title('Yetki geçerli, ilan yeniden yayında')->send();
                            } catch (\Illuminate\Validation\ValidationException $error) {
                                Notification::make()->danger()->title('İlan yayınlanamadı')->body(collect($error->errors())->flatten()->implode(' '))->send();
                            }
                        }),
                    Tables\Actions\EditAction::make(),
                    static::assignConsultantTableAction(),
                    Tables\Actions\DeleteAction::make()
                        ->hidden(fn (): bool => static::isZiyadeConsultant())
                        ->label('İlanı kaldır')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('İlan kalıcı olarak silinsin mi?')
                        ->modalDescription('Bu işlem geri alınamaz. İlan ve ilişkili panel kayıtları kalıcı olarak silinecek.'),
                    Tables\Actions\Action::make('unpublish')
                        ->label('İlanı yayından kaldır')
                        ->icon('heroicon-o-eye-slash')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('İlan yayından kaldırılsın mı?')
                        ->modalDescription('İlan silinmeden panelde korunacak, ziyaretçilere gösterilmeyecek ve durumu Yayında değil olarak güncellenecek.')
                        ->disabled(fn (Listing $record): bool => ! ($record->is_active && $record->publication_status === 'approved'))
                        ->action(function (Listing $record): void {
                            app(ListingPublicationService::class)->unpublish($record, auth()->user());
                            Notification::make()->warning()->title('İlan yayından kaldırıldı')->send();
                        }),
                    Tables\Actions\Action::make('approve')
                        ->label('Onayla')->icon('heroicon-o-check-circle')->color('success')
                        ->requiresConfirmation()
                        ->visible(fn (Listing $record): bool => auth()->user()?->role === UserRole::SUPERVISOR && $record->publication_status === 'pending_approval')
                        ->action(function (Listing $record): void {
                            app(ListingPublicationService::class)->approve($record, auth()->user());
                            Notification::make()->success()->title('İlan yayınlandı')->send();
                        }),
                    Tables\Actions\Action::make('reject')
                        ->label('Reddet')->icon('heroicon-o-x-circle')->color('danger')
                        ->requiresConfirmation()
                        ->visible(fn (Listing $record): bool => auth()->user()?->role === UserRole::SUPERVISOR && $record->publication_status === 'pending_approval')
                        ->action(function (Listing $record): void {
                            app(ListingPublicationService::class)->reject($record, auth()->user());
                            Notification::make()->warning()->title('İlan reddedildi')->send();
                        }),
                ])
                    ->label('İşlemler')
                    ->icon('heroicon-m-ellipsis-horizontal')
                    ->iconButton()
                    ->dropdownWidth('xs'),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListListings::route('/'),
            'create' => Pages\CreateListing::route('/create'),
            'edit' => Pages\EditListing::route('/{record}/edit'),
        ];
    }

    public static function canCreate(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->role === UserRole::SUPERVISOR
            || ! app(ListingQuotaService::class)->hasReachedLimit($user);
    }

    public static function termDates(Listing $record): string
    {
        $term = ListingTerm::for($record);
        $text = 'Yayın: '.ListingTerm::date($term['published_at']).' · Bitiş: '.($term['unlimited'] ? 'Süresiz' : ListingTerm::date($term['expires_at']));

        return $term['deletes_at'] ? $text.' · Silinme: '.ListingTerm::date($term['deletes_at']) : $text;
    }

    /** Ziyade Emlak danışmanı ilan silemez. */
    public static function isZiyadeConsultant(): bool
    {
        $user = auth()->user();

        return $user?->role === UserRole::CONSULTANT && $user->isZiyadeConsultant();
    }

    /** @return array<int, string> */
    public static function ziyadeConsultantOptions(): array
    {
        return User::ziyadeConsultants()->where('account_status', \App\Enums\AccountStatus::ACTIVE->value)
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /** İlanı başka danışmana atayabilen: Ziyade ilanında supervisor, kendi ilanında emlak işletmesi. */
    public static function canAssignConsultant(Listing $record): bool
    {
        $user = auth()->user();

        return ($user?->role === UserRole::SUPERVISOR && $record->isZiyadeListing())
            || ($user?->role === UserRole::AGENT && (int) $record->user_id === (int) $user->id);
    }

    /** @return array<int, string> İlan sahibinin aktif danışmanları. */
    public static function consultantOptionsFor(Listing $record): array
    {
        if ($record->isZiyadeListing()) {
            return static::ziyadeConsultantOptions();
        }

        return User::query()->where('role', UserRole::CONSULTANT->value)
            ->where('account_status', \App\Enums\AccountStatus::ACTIVE->value)
            ->whereHas('consultantAssignments', fn (Builder $q) => $q->where('agent_id', $record->user_id)->where('status', 'active'))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    private static function assignConsultantTableAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('assignConsultant')
            ->label('Danışman ata / değiştir')
            ->icon('heroicon-o-user-plus')
            ->visible(fn (Listing $record): bool => static::canAssignConsultant($record))
            ->fillForm(fn (Listing $record): array => ['assigned_consultant_id' => $record->assigned_consultant_id])
            ->form([
                \Filament\Forms\Components\Select::make('assigned_consultant_id')
                    ->label(fn (Listing $record): string => $record->isZiyadeListing() ? 'Ziyade Emlak danışmanı' : 'İlgilenen danışman')
                    ->options(fn (Listing $record): array => static::consultantOptionsFor($record))
                    ->placeholder(fn (Listing $record): string => $record->isZiyadeListing() ? 'Danışman yok (0530 360 77 69 gösterilir)' : 'Danışman yok (işletme bilgileri gösterilir)')
                    ->searchable(),
            ])
            ->action(function (Listing $record, array $data): void {
                $record->forceFill(['assigned_consultant_id' => $data['assigned_consultant_id'] ?: null])->save();
                Notification::make()->success()->title('İlan danışmanı güncellendi')->send();
            });
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        /** @var User $user */
        $user = auth()->user();

        // Eğer kullanıcı AGENT ise sadece kendi ilanlarını görsün
        if ($user?->role === UserRole::CONSULTANT) {
            // Danışman: yalnız şu an bağlı olduğu işletmenin ilanlarından kendisine atanmış olanlar (atama yoksa
            // kendi girdikleri) ve danışman olmadan önce bireysel verdiği kendi ilanları. Ayrılınca erişim biter.
            $businessIds = $user->consultantAssignments()->where('status', 'active')->pluck('agent_id');

            return $query->where(fn (Builder $query) => $query
                ->where('user_id', $user->id)
                ->orWhere(fn (Builder $query) => $query
                    ->whereIn('user_id', $businessIds)
                    ->where(fn (Builder $query) => $query
                        ->where('assigned_consultant_id', $user->id)
                        ->orWhere(fn (Builder $query) => $query->whereNull('assigned_consultant_id')->where('created_by_id', $user->id)))));
        }

        if ($user && in_array($user->role, [UserRole::AGENT, UserRole::INDIVIDUAL], true)) {
            return $query->where('user_id', $user->id);
        }

        // SUPERVISOR tüm ilanları görür
        return $query;
    }
}
