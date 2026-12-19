<?php

namespace App\Filament\Resources\RentPeriodRateResource\Pages;

use App\Filament\Resources\RentPeriodRateResource;
use App\Services\TuikRentRateSync;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListRentPeriodRates extends ListRecords
{
    protected static string $resource = RentPeriodRateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncTuik')
                ->label('TÜİK\'ten şimdi çek')
                ->icon('heroicon-o-arrow-path')
                ->color('success')
                ->action(function (): void {
                    try {
                        $result = app(TuikRentRateSync::class)->sync();
                    } catch (\Throwable $exception) {
                        report($exception);
                        Notification::make()->title('TÜİK\'e ulaşılamadı')->body($exception->getMessage())->danger()->send();

                        return;
                    }
                    $notification = Notification::make()->title($result['message']);
                    $result['status'] === 'conflict' ? $notification->warning() : $notification->success();
                    $notification->send();
                }),
            CreateAction::make(),
        ];
    }
}
