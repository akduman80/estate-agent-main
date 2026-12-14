<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Services\Greetings\GreetingPublisher;
use App\Services\Greetings\SpecialDays;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\RateLimiter;

class SpecialDayVideos extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-film';
    protected static ?string $navigationGroup = 'Sistem';
    protected static ?string $navigationLabel = 'Özel Gün Videoları';
    protected static ?string $title = 'Özel Gün Videoları (Cuma, Bayram, Kandil)';
    protected static string $view = 'filament.pages.special-day-videos';

    public ?array $data = [];
    public ?string $previewUrl = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->role === UserRole::SUPERVISOR;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $s = GreetingPublisher::settings();
        $this->form->fill([
            'greetings_enabled' => $s['enabled'], 'greetings_whatsapp' => $s['whatsapp'], 'greetings_instagram' => $s['instagram'],
            'greetings_facebook' => $s['facebook'], 'instagram_user_id' => $s['instagram_user_id'], 'facebook_page_id' => $s['facebook_page_id'],
        ]);
    }

    public function form(Form $form): Form
    {
        $s = GreetingPublisher::settings();

        return $form->schema([
            Forms\Components\Toggle::make('greetings_enabled')->label('Otomatik özel gün videoları açık'),
            Forms\Components\Toggle::make('greetings_whatsapp')->label('WhatsApp Durum\'da paylaş'),
            Forms\Components\Toggle::make('greetings_instagram')->label('Instagram\'da Reels olarak paylaş'),
            Forms\Components\Toggle::make('greetings_facebook')->label('Facebook Sayfası\'nda paylaş'),
            Forms\Components\TextInput::make('instagram_user_id')->label('Instagram hesap kimliği (IG User ID)')->maxLength(40),
            Forms\Components\TextInput::make('instagram_token')->label('Instagram erişim anahtarı')->password()->revealable(false)
                ->helperText($s['has_instagram_token'] ? 'Kayıtlı. Değiştirmek için yenisini yazın.' : 'Henüz girilmedi.')->dehydrated(),
            Forms\Components\TextInput::make('facebook_page_id')->label('Facebook Sayfa kimliği (Page ID)')->maxLength(40),
            Forms\Components\TextInput::make('facebook_token')->label('Facebook Sayfa erişim anahtarı')->password()->revealable(false)
                ->helperText($s['has_facebook_token'] ? 'Kayıtlı. Değiştirmek için yenisini yazın.' : 'Henüz girilmedi.')->dehydrated(),
        ])->statePath('data');
    }

    public function save(): void
    {
        $this->guard('save');
        $state = $this->form->getState();
        GreetingPublisher::saveSettings([
            'greetings_enabled' => (bool) ($state['greetings_enabled'] ?? false),
            'greetings_whatsapp' => (bool) ($state['greetings_whatsapp'] ?? false),
            'greetings_instagram' => (bool) ($state['greetings_instagram'] ?? false),
            'greetings_facebook' => (bool) ($state['greetings_facebook'] ?? false),
            'instagram_user_id' => preg_replace('/\D/', '', (string) ($state['instagram_user_id'] ?? '')),
            'facebook_page_id' => preg_replace('/\D/', '', (string) ($state['facebook_page_id'] ?? '')),
        ], $state['instagram_token'] ?? null, $state['facebook_token'] ?? null);
        $this->data['instagram_token'] = null;
        $this->data['facebook_token'] = null;
        Notification::make()->title('Özel gün ayarları kaydedildi')->success()->send();
    }

    public function previewNext(): void
    {
        $this->guard('preview', 3);
        $next = collect(app(SpecialDays::class)->upcoming())->first();
        if (! $next) {
            Notification::make()->title('Yaklaşan özel gün yok.')->warning()->send();

            return;
        }
        try {
            $this->previewUrl = app(GreetingPublisher::class)->preview($next);
            Notification::make()->title('Önizleme hazır: '.$next['title'])->success()->send();
        } catch (\Throwable $exception) {
            report($exception);
            Notification::make()->title('Önizleme oluşturulamadı')->danger()->send();
        }
    }

    public function upcoming(): array
    {
        return array_slice(app(SpecialDays::class)->upcoming(), 0, 12);
    }

    public function logEntries(): array
    {
        return array_slice((array) Setting::get('greetings_log', []), 0, 15);
    }

    public function calendarWarning(): ?string
    {
        $last = app(SpecialDays::class)->lastConfiguredReligiousDate();

        return $last && $last < now('Europe/Istanbul')->addDays(60)->toDateString()
            ? 'Dinî günler takvimi '.$last.' tarihine kadar girilmiş. Bir sonraki yılın Diyanet takvimi config/special_days.php dosyasına eklenmeli.'
            : null;
    }

    private function guard(string $action, int $max = 5): void
    {
        abort_unless(static::canAccess(), 403);
        $key = 'special-days:'.$action.':'.auth()->id();
        abort_if(RateLimiter::tooManyAttempts($key, $max), 429);
        RateLimiter::hit($key, 60);
    }
}
