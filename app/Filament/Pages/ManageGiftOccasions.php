<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Services\GiftOccasionCalendar;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ManageGiftOccasions extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $navigationGroup = 'İçerik';
    protected static ?string $navigationLabel = 'Özel Günler ve Reklam Yönetimi';
    protected static ?string $title = 'Özel Günler ve Reklam Yönetimi';
    protected static string $view = 'filament.pages.manage-gift-occasions';
    public ?array $data = [];
    #[Locked] public string $revision = '';
    #[Locked] public ?string $previewHtml = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        return $user && $user->isActive() && $user->email_verified_at && $user->role === UserRole::SUPERVISOR;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $stored = Setting::where('key', config('gift_occasions.setting_key'))->first()?->value;
        $this->revision = $this->hash($stored);
        $this->form->fill($stored ?? app(GiftOccasionCalendar::class)->defaults());
    }

    private function hash(?array $data): string { return hash('sha256', json_encode($data)); }

    private function mediaLimitKilobytes(): int
    {
        $limits = [20480];
        foreach (['upload_max_filesize', 'post_max_size'] as $setting) {
            $bytes = ini_parse_quantity((string) ini_get($setting));
            if ($bytes > 0) $limits[] = max(1, (int) floor($bytes / 1024));
        }
        return min($limits);
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Yayın ve hareket ayarları')->schema([
                Forms\Components\Toggle::make('enabled')->label('Mağazada reklam alanını göster')->default(true),
                Forms\Components\TextInput::make('interval')->label('Geçiş süresi (saniye)')->numeric()->integer()->minValue(3)->maxValue(30)->default(5)->required(),
                Forms\Components\DatePicker::make('mourning_start')->label('Millî yas başlangıcı')->requiredWith('mourning_end'),
                Forms\Components\DatePicker::make('mourning_end')->label('Millî yas bitişi')->requiredWith('mourning_start')->afterOrEqual('mourning_start'),
            ])->columns(2)->description('Tüm tarihler Türkiye saatine göredir. Millî yas aralığında yalnız saygı mesajı gösterilir. Anma günlerinde ürün tanıtımı otomatik kapanır.'),
            Forms\Components\Repeater::make('events')->label('Özel günler ve reklamlar')->addActionLabel('Yeni özel gün ekle')->maxItems(150)->collapsed()->reorderable(false)
                ->extraItemActions([
                    Forms\Components\Actions\Action::make('previewOccasion')->label('Bu reklamı önizle')->icon('heroicon-o-eye')
                        ->action(function (array $arguments, Forms\Components\Repeater $component): void {
                            abort_unless(static::canAccess(), 403);
                            $item = $component->getItemState($arguments['item']);
                            $item['active'] = true;
                            $year = ($item['rule'] ?? '') === 'once' ? (int) substr($item['date'], 0, 4) : (int) now('Europe/Istanbul')->year;
                            $bundle = app(GiftOccasionCalendar::class)->bundle(['enabled' => true, 'interval' => $this->data['interval'] ?? 5, 'events' => [$item]], $year);
                            $bundle['preview_event'] = collect($bundle['events'])->first(fn ($e) => str_starts_with($e['date'], (string) $year)) ?? ($bundle['perennials'][0] ?? null);
                            $this->previewHtml = view('gifts.occasions-preview', compact('bundle'))->render();
                        }),
                ])
                ->itemLabel(fn (array $state): string => ($state['title'] ?? 'Yeni özel gün').(($state['active'] ?? true) ? '' : ' · Pasif'))
                ->schema([
                    Forms\Components\Hidden::make('id')->default(fn () => 'custom-'.Str::uuid()),
                    Forms\Components\TextInput::make('title')->label('Özel gün / reklam başlığı')->required()->maxLength(130),
                    Forms\Components\Toggle::make('active')->label('Aktif')->default(true),
                    Forms\Components\Select::make('rule')->label('Takvim kuralı')->options(['annual' => 'Her yıl aynı gün', 'once' => 'Yalnız seçilen tarih', 'mother' => 'Mayısın ikinci pazarı', 'father' => 'Haziranın üçüncü pazarı', 'religious' => 'Diyanet resmî takvimi', 'always' => 'Boş dönemlerde yıl boyunca'])->default('annual')->required()->live(),
                    Forms\Components\DatePicker::make('date')->label('Özel gün tarihi')->required(fn (Forms\Get $get) => in_array($get('rule'), ['annual', 'once']))->visible(fn (Forms\Get $get) => in_array($get('rule'), ['annual', 'once']))->helperText('Her yıl tekrarında yalnız ay ve gün kullanılır. 29 Şubat yalnız artık yıllarda görünür.'),
                    Forms\Components\Select::make('religious_name')->label('Resmî dinî gün')->options(array_combine($names = ['Miraç Kandili', 'Berat Kandili', 'Ramazan Ayı', 'Kadir Gecesi', 'Ramazan Bayramı Arefesi', 'Ramazan Bayramı', 'Kurban Bayramı Arefesi', 'Kurban Bayramı', 'Hicri Yılbaşı', 'Aşure Günü', 'Mevlid Kandili', 'Üç Ayların Başlangıcı', 'Regaip Kandili'], $names))->required(fn (Forms\Get $get) => $get('rule') === 'religious')->visible(fn (Forms\Get $get) => $get('rule') === 'religious'),
                    Forms\Components\Select::make('theme')->label('Görsel tema')->options(config('gift_occasions.themes'))->default('celebrate')->required(),
                    Forms\Components\Toggle::make('respect')->label('Saygı / anma görünümü (ürün ve satış çağrısı yok)')->default(false),
                    Forms\Components\Textarea::make('copy')->label('Reklam metni')->rows(2)->required()->maxLength(250),
                    Forms\Components\CheckboxList::make('products')->label('Mevcut mağaza ürünleri')->options(config('gift_occasions.products'))->columns(2),
                    Forms\Components\DatePicker::make('start')->label('Özel reklam başlangıcı')->helperText('Boşsa özel günden 15 gün önce başlar. Doluysa yalnız bu kesin tarih aralığında gösterilir.'),
                    Forms\Components\DatePicker::make('end')->label('Özel reklam bitişi')->afterOrEqual('start')->helperText('Özel gün / dönem bittikten sonra reklam otomatik kalkar.'),
                    Forms\Components\FileUpload::make('media')->label('Görsel / sessiz video')->disk('gift_occasions')->directory('gift-occasions')->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'video/mp4'])->maxSize(fn () => $this->mediaLimitKilobytes())->visibility('public')
                        ->saveUploadedFileUsing(function (TemporaryUploadedFile $file): string {
                            abort_unless(static::canAccess(), 403);
                            $video = $file->getMimeType() === 'video/mp4';
                            $path = 'gift-occasions/'.Str::uuid().($video ? '.mp4' : '.webp');
                            if ($video) {
                                Storage::disk('gift_occasions')->put($path, file_get_contents($file->getRealPath()));
                            } else {
                                $image = \Intervention\Image\ImageManager::gd()->read($file->getRealPath())->scaleDown(width: 1600, height: 1200)->toWebp(82);
                                Storage::disk('gift_occasions')->put($path, (string) $image);
                            }
                            return $path;
                        })->helperText(fn () => 'Mevcut sunucuda en fazla '.number_format($this->mediaLimitKilobytes() / 1024, 1, ',', '').' MB. JPG/PNG/WebP görseller WebP olarak optimize edilir. MP4 sessiz ve otomatik oynatılır. SVG ve dış bağlantı kabul edilmez.'),
                    Forms\Components\Textarea::make('media_credit')->label('Kaynak ve ticari kullanım / lisans bilgisi')->maxLength(1000)->requiredWith('media')->helperText('Kendi çekiminizse belirtin. Üçüncü taraf içerikte kaynak URL, eser sahibi ve ticari kullanım lisansını kaydedin.'),
                    Forms\Components\TextInput::make('source')->label('Takvim kaynağı (isteğe bağlı)')->url()->maxLength(1500),
                ])->columns(2),
        ])->statePath('data');
    }

    private function validated(): array
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        foreach ($data['events'] as $i => &$event) {
            $event['id'] ??= 'custom-'.Str::uuid();
            if (($event['media'] ?? null) && (! preg_match('~^gift-occasions/[a-zA-Z0-9_-]+\.(webp|mp4)$~D', $event['media']) || ! Storage::disk('gift_occasions')->exists($event['media']))) {
                throw ValidationException::withMessages(['data.events.'.$i.'.media' => 'Yalnız bu modüle yüklenen yerel medya kullanılabilir.']);
            }
        }
        unset($event);
        return $data;
    }

    public function save(): void
    {
        $data = $this->validated();
        DB::transaction(function () use ($data): void {
            $row = Setting::where('key', config('gift_occasions.setting_key'))->lockForUpdate()->first();
            if (! hash_equals($this->revision, $this->hash($row?->value))) throw ValidationException::withMessages(['data.enabled' => 'Başka bir yönetici ayarları değiştirdi. Sayfayı yenileyip tekrar düzenleyin.']);
            Setting::updateOrCreate(['key' => config('gift_occasions.setting_key')], ['value' => $data]);
        });
        Setting::clearCache(config('gift_occasions.setting_key'));
        $this->revision = $this->hash($data);
        Notification::make()->title('Özel günler ve reklam ayarları kaydedildi')->success()->send();
    }

    public function preview(): void
    {
        $data = $this->validated();
        $data['enabled'] = true;
        $bundle = app(GiftOccasionCalendar::class)->bundle($data);
        $this->previewHtml = view('gifts.occasions-preview', compact('bundle'))->render();
    }
}
