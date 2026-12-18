<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Services\SosyalMedyaHub;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** İlan sayfasındaki "Tüm platformlarda paylaş" düğmesinin bağlandığı Sosyal Medya uygulaması. */
class SosyalMedyaBaglantisi extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-share';
    protected static ?string $navigationGroup = 'Sistem';
    protected static ?string $navigationLabel = 'Sosyal Medya Bağlantısı';
    protected static ?string $title = 'Sosyal Medya Bağlantısı';
    protected static string $view = 'filament.pages.sosyal-medya-baglantisi';

    public ?array $data = [];

    public ?array $accounts = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->role === UserRole::SUPERVISOR;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill(['url' => SosyalMedyaHub::settings()['url'], 'api_key' => null]);
    }

    public function form(Form $form): Form
    {
        $hasKey = SosyalMedyaHub::settings()['has_key'];

        return $form->schema([
            Forms\Components\TextInput::make('url')->label('Sosyal Medya uygulamasının adresi')
                ->placeholder('https://sosyal.zydemlak.com')->url()->required()
                ->helperText('Uygulamada Ayarlar > "Siteden paylaşım" bölümündeki adres.'),
            Forms\Components\TextInput::make('api_key')->label('Dış bağlantı anahtarı')->password()->revealable()
                ->required(! $hasKey)
                ->helperText($hasKey ? 'Kayıtlı. Değiştirmek için yenisini yazın, boş bırakırsanız eskisi kalır.' : 'Uygulamada Ayarlar > "Siteden paylaşım" bölümündeki anahtar.'),
        ])->statePath('data');
    }

    public function save(): void
    {
        $this->guard('save');
        $state = $this->form->getState();
        SosyalMedyaHub::saveSettings((string) $state['url'], $state['api_key'] ?? null);
        $this->form->fill(['url' => SosyalMedyaHub::settings()['url'], 'api_key' => null]);
        Notification::make()->title('Sosyal Medya bağlantısı kaydedildi')->success()->send();
    }

    public function testConnection(): void
    {
        $this->guard('test', 5);
        try {
            $this->accounts = app(SosyalMedyaHub::class)->accounts();
            Notification::make()->title('Bağlantı çalışıyor: '.count($this->accounts).' açık hesap')->success()->send();
        } catch (Throwable $e) {
            $this->accounts = null;
            Notification::make()->title('Bağlanılamadı')->body($e->getMessage())->danger()->send();
        }
    }

    private function guard(string $action, int $max = 10): void
    {
        abort_unless(static::canAccess(), 403);
        $key = 'sosyal-medya-baglanti:'.$action.':'.auth()->id();
        abort_if(RateLimiter::tooManyAttempts($key, $max), 429);
        RateLimiter::hit($key, 60);
    }
}
