<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Models\WhatsappStatusShare;
use App\Services\EvolutionClient;
use App\Services\WhatsappStatusPoster;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\RateLimiter;

class WhatsappStatusSharing extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-megaphone';
    protected static ?string $navigationGroup = 'Sistem';
    protected static ?string $navigationLabel = 'WhatsApp Durum Paylaşımı';
    protected static ?string $title = 'WhatsApp Durum Paylaşımı';
    protected static string $view = 'filament.pages.whatsapp-status-sharing';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->role === UserRole::SUPERVISOR;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $s = WhatsappStatusPoster::settings();
        $s['slots'] = implode(',', $s['slots']);
        $this->form->fill($s);
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Toggle::make('enabled')->label('Otomatik durum paylaşımı açık'),
            Forms\Components\TextInput::make('slots')->label('Paylaşım saatleri')->helperText('Virgülle ayırın, Türkiye saati. Örnek: 09:00,19:00')
                ->required()->regex('/^\d{2}:\d{2}(,\s*\d{2}:\d{2})*$/'),
            Forms\Components\TextInput::make('per_slot')->label('Her saatte paylaşılacak ilan sayısı')->numeric()->minValue(1)->maxValue(5)->required(),
            Forms\Components\TextInput::make('max_recipients')->label('Durumu görecek en fazla kişi')->integer()->minValue(1)->required(),
            Forms\Components\Select::make('mode')->label('Paylaşım şekli')->options(['image' => 'İlan fotoğrafı + açıklama + bağlantı', 'text' => 'Sadece yazı + bağlantı'])->required(),
            Forms\Components\Toggle::make('only_own')->label('Sadece Ziyade Emlak (admin) ilanlarını paylaş'),
        ])->statePath('data');
    }

    public function save(): void
    {
        $this->guard('save');
        $state = $this->form->getState();
        WhatsappStatusPoster::saveSettings([
            'enabled' => (bool) $state['enabled'], 'slots' => preg_replace('/\s+/', '', (string) $state['slots']),
            'per_slot' => (int) $state['per_slot'], 'only_own' => (bool) $state['only_own'], 'mode' => $state['mode'],
            'max_recipients' => (int) $state['max_recipients'],
        ]);
        Notification::make()->title('Durum paylaşım ayarları kaydedildi')->success()->send();
    }

    public function testShare(): void
    {
        $this->guard('test', 2);
        if (app(EvolutionClient::class)->state() !== 'open') {
            Notification::make()->title('WhatsApp bağlı değil. Önce WhatsApp Bildirimleri sayfasından bağlayın.')->warning()->send();

            return;
        }
        $poster = app(WhatsappStatusPoster::class);
        $listing = $poster->queue(1)->first();
        if (! $listing) {
            Notification::make()->title('Paylaşılacak yayında ilan yok.')->warning()->send();

            return;
        }
        $ok = $poster->post($listing, null, true);
        Notification::make()->title($ok ? 'Deneme paylaşımı gönderildi: '.$listing->title : 'Deneme paylaşımı gönderilemedi')->{$ok ? 'success' : 'danger'}()->send();
    }

    public function shares()
    {
        abort_unless(static::canAccess(), 403);

        return WhatsappStatusShare::with('listing:id,title,slug')
            ->whereNotNull('status')->orWhereNotNull('shared_at')
            ->orderByRaw('COALESCE(created_at, shared_at) DESC')->limit(20)->get();
    }

    public function upcoming()
    {
        abort_unless(static::canAccess(), 403);

        return app(WhatsappStatusPoster::class)->queue(6);
    }

    public function stats(): array
    {
        $since = now('Europe/Istanbul')->subDays(30)->toDateString();

        return [
            'today' => WhatsappStatusShare::where('shared_on', now('Europe/Istanbul')->toDateString())->where('is_test', false)->where('status', 'accepted')->count(),
            'week' => WhatsappStatusShare::where('shared_on', '>=', now('Europe/Istanbul')->subDays(7)->toDateString())->where('is_test', false)->where('status', 'accepted')->count(),
            'month' => WhatsappStatusShare::where('shared_on', '>=', $since)->where('is_test', false)->where('status', 'accepted')->count(),
        ];
    }

    private function guard(string $action, int $max = 5): void
    {
        abort_unless(static::canAccess(), 403);
        $key = 'wa-status:'.$action.':'.auth()->id();
        abort_if(RateLimiter::tooManyAttempts($key, $max), 429);
        RateLimiter::hit($key, 60);
    }
}
