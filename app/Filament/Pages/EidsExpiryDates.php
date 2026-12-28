<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Filament\Portal\Resources\ListingResource;
use App\Models\Listing;
use App\Services\EidsExpiryService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EidsExpiryDates extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = 'EİDS';

    protected static ?string $navigationLabel = 'Bitiş Tarihleri';

    protected static ?string $title = 'EİDS Bitiş Tarihleri';

    protected static ?string $slug = 'eids-bitis-tarihleri';

    protected static string $view = 'filament.pages.eids-expiry-dates';

    public static function canAccess(): bool
    {
        return auth()->user()?->role === UserRole::SUPERVISOR;
    }

    public function table(Table $table): Table
    {
        $days = (int) config('eids_expiry.list_days');

        return $table
            ->query(Listing::query()->with(['user', 'eidsVerification'])->withAggregate('eidsVerification as eids_ends_at', 'expires_at')
                ->where('eids_exempt', false)->whereIn('publication_status', ['approved', EidsExpiryService::STATUS])
                ->whereHas('eidsVerification', fn (Builder $q) => $q->whereNotNull('expires_at')))
            ->defaultSort('eids_ends_at')
            ->columns([
                Tables\Columns\TextColumn::make('eids_ends_at')->label('EİDS bitişi')->sortable()
                    ->formatStateUsing(fn (Listing $record): string => EidsExpiryService::format($record->eidsVerification->expires_at))
                    ->description(fn (Listing $record): string => self::remaining($record))
                    ->badge()->color(fn (Listing $record): string => match (true) {
                        $record->eidsVerification->expires_at->isPast() => 'danger',
                        $record->eidsVerification->expires_at->lte(now()->addDays($days)) => 'warning',
                        default => 'success',
                    }),
                Tables\Columns\TextColumn::make('id')->label('İlan No')->prefix('#')->searchable()->visibleFrom('lg'),
                Tables\Columns\TextColumn::make('title')->label('Başlık')->searchable()->limit(45)->wrap()
                    ->description(fn (Listing $record): string => "#{$record->id} · {$record->user?->name}"),
                Tables\Columns\TextColumn::make('user.name')->label('İlan sahibi')->searchable()->visibleFrom('xl'),
                Tables\Columns\TextColumn::make('publication_status')->label('Durum')->badge()->visibleFrom('md')
                    ->formatStateUsing(fn (string $state): string => $state === EidsExpiryService::STATUS ? 'EİDS süresi doldu' : 'Yayında')
                    ->color(fn (string $state): string => $state === EidsExpiryService::STATUS ? 'danger' : 'success'),
                Tables\Columns\TextColumn::make('eidsVerification.expiry_checked_at')->label('Son EİDS kontrolü')->visibleFrom('lg')
                    ->dateTime('d.m.Y H:i', 'Europe/Istanbul')->placeholder('Henüz yok')
                    ->description(fn (Listing $record): ?string => match ($record->eidsVerification->expiry_check_result) {
                        'valid' => 'Yetki geçerli', 'rejected' => 'Yetki bulunamadı', 'unavailable' => 'EİDS cevap vermedi', default => null,
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('sure')->label('Göster')->default('acil')
                    ->options(['acil' => "Süresi dolan ve {$days} gün içinde dolacak", 'dolan' => 'Süresi dolan', 'yaklasan' => "{$days} gün içinde dolacak"])
                    ->placeholder('Tümü')
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null) ? $query
                        : $query->whereHas('eidsVerification', fn (Builder $q) => $q
                            ->when($data['value'] !== 'dolan', fn (Builder $q) => $q->where('expires_at', '<=', now()->addDays($days)))
                            ->when($data['value'] === 'dolan', fn (Builder $q) => $q->where('expires_at', '<=', now()))
                            ->when($data['value'] === 'yaklasan', fn (Builder $q) => $q->where('expires_at', '>', now())))),
            ], layout: Tables\Enums\FiltersLayout::AboveContent)
            ->actions([Tables\Actions\ActionGroup::make([
                Tables\Actions\Action::make('check')->label('EİDS\'ten sor')->icon('heroicon-o-arrow-path')
                    ->action(function (Listing $record): void {
                        abort_unless(static::canAccess(), 403);
                        $check = app(EidsExpiryService::class)->refresh($record);
                        $ends = EidsExpiryService::format($record->eidsVerification->expires_at);
                        match ($check['state']) {
                            'valid' => Notification::make()->success()->title("Yetki geçerli, bitiş: {$ends}")->send(),
                            'rejected' => Notification::make()->danger()->title('EİDS\'te geçerli yetki bulunamadı')->body($check['message'])->send(),
                            default => Notification::make()->warning()->title('EİDS cevap vermedi')->body($check['message'])->send(),
                        };
                    }),
                Tables\Actions\Action::make('open')->label('İlanı aç')->icon('heroicon-o-pencil-square')
                    ->url(fn (Listing $record): string => ListingResource::getUrl('edit', ['record' => $record], panel: 'admin')),
            ])->label('İşlemler')->icon('heroicon-m-ellipsis-horizontal')->iconButton()])
            ->emptyStateHeading('Bu aralıkta ilan yok')
            ->paginated([25, 50, 100]);
    }

    private static function remaining(Listing $record): string
    {
        $ends = $record->eidsVerification->expires_at;

        return $ends->isPast() ? 'Süresi doldu' : 'Kalan: '.(int) floor(now()->diffInDays($ends)).' gün';
    }
}
