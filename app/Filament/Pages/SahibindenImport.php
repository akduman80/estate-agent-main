<?php

namespace App\Filament\Pages;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\SahibindenImport as ImportService;
use App\Services\SahibindenImportFile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

class SahibindenImport extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrow-down-tray';

    protected static ?string $navigationGroup = 'Yönetim';

    protected static ?string $navigationLabel = 'Sahibinden İlan Aktarımı';

    protected static ?string $title = 'Sahibinden İlan Aktarımı';

    protected static string $view = 'filament.pages.sahibinden-import';

    public ?array $data = [];

    public array $choices = [];

    #[Locked]
    public array $preview = [];

    #[Locked]
    public array $results = [];

    #[Locked]
    public ?string $previewKey = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && $user->role === UserRole::SUPERVISOR && $user->isActive() && $user->email_verified_at;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            FileUpload::make('source')->label('İzinli dosya (JSON / CSV / XML: 5 MB; resmî ZIP: 200 MB)')
                ->disk('local')->directory(fn () => 'sahibinden-import-inputs/'.auth()->id())->maxSize(204800)
                ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed', 'application/json', 'text/plain', 'text/csv', 'application/csv', 'text/xml', 'application/xml'])
                ->storeFileNamesIn('sourceName'),
            Textarea::make('manual')->label('Tekli / manuel aktarım JSON’u')
                ->helperText('Dosya yerine listings dizisi girilebilir. Fotoğraflar dosya adıyla eşleştirilir; bağlantılar indirilmez.')
                ->rows(5)->maxLength(5242880),
            Repeater::make('assignments')->label('Kaynak danışman → mevcut hesap eşleştirmesi')->schema([
                TextInput::make('source_advisor')->label('Dosyadaki danışman adı / kodu')->required()->maxLength(255),
                Select::make('owner_id')->label('İlan sahibi emlakçı hesabı')->required()->searchable()
                    ->options(fn () => User::query()->where('role', UserRole::AGENT->value)->orWhere('id', auth()->id())->pluck('name', 'id')),
                Select::make('advisor_id')->label('İlanı yönetecek danışman hesabı')->required()->searchable()
                    ->options(fn () => User::query()->whereIn('role', [UserRole::AGENT->value, UserRole::CONSULTANT->value])->orWhere('id', auth()->id())->pluck('name', 'id')),
            ])->columns(3)->maxItems(30),
            FileUpload::make('photos')->label('İzinli özgün fotoğraflar (her dosya en fazla 15 MB)')
                ->disk('public')->directory(fn () => 'listings/images/'.auth()->id())
                ->image()->multiple()->maxFiles(350)->maxSize(15360)->storeFileNamesIn('photoNames')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                ->helperText('Mevcut public medya diski ve R2 sürücüsü kullanılır. Aynı adlı farklı fotoğrafları yüklemeden önce yeniden adlandırın.'),
            Toggle::make('permission')->label('Bu ilan ve fotoğrafları aktarma yetkim var; kaynağı izinli yöntemle edindim.')->accepted(),
        ])->statePath('data');
    }

    public function prepare(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        $this->resetValidation();
        if ((bool) ($data['source'] ?? null) === (bool) ($data['manual'] ?? null)) {
            $this->addError('source', 'Dosya veya manuel JSON seçeneklerinden yalnız birini kullanın.');

            return;
        }
        if (! empty($data['source']) && (! str_starts_with($data['source'], 'sahibinden-import-inputs/'.auth()->id().'/')
            || str_contains($data['source'], '..') || str_contains($data['source'], '\\'))) {
            $this->addError('source', 'Kaynak dosya yolu doğrulanamadı.');

            return;
        }
        $extension = ! empty($data['source']) ? pathinfo($data['sourceName'] ?? '', PATHINFO_EXTENSION) : 'json';
        $package = ! empty($data['source'])
            ? app(SahibindenImportFile::class)->parsePath(Storage::disk('local')->path($data['source']), $extension)
            : ['rows' => app(SahibindenImportFile::class)->parse($data['manual'], 'json'), 'photos' => []];
        $rows = $package['rows'];
        $assignments = [];
        foreach ($data['assignments'] ?? [] as $mapping) {
            if (isset($assignments[$mapping['source_advisor']])) {
                $this->addError('source', 'Aynı kaynak danışman için birden fazla eşleştirme var.');

                return;
            }
            $assignments[$mapping['source_advisor']] = $mapping;
        }
        $photos = $package['photos'];
        foreach ($data['photos'] ?? [] as $path) {
            $name = $data['photoNames'][$path] ?? basename($path);
            if (isset($photos[$name])) {
                $this->addError('source', 'Tekrarlanan fotoğraf dosya adı: '.$name);

                return;
            }
            $photos[$name] = $path;
        }
        $this->preview = app(ImportService::class)->preview($rows, $assignments, auth()->user(), $photos);
        $this->choices = [];
        $this->results = [];
        if ($this->previewKey) {
            Cache::forget($this->previewKey);
        }
        $this->previewKey = 'sahibinden-preview:'.auth()->id().':'.Str::uuid();
        Cache::put($this->previewKey, ['actor' => auth()->id(), 'rows' => $rows,
            'assignments' => $assignments, 'photos' => $photos, 'preview' => $this->preview], now()->addHour());
    }

    public function transfer(): void
    {
        abort_unless(static::canAccess(), 403);
        $stored = $this->previewKey ? Cache::get($this->previewKey) : null;
        if (! $stored || $stored['actor'] !== auth()->id()) {
            $this->addError('source', 'Önizleme süresi doldu. Yeniden önizleyin.');

            return;
        }
        $this->results = app(ImportService::class)->execute($stored['rows'], $stored['assignments'],
            $this->choices, $stored['preview'], $stored['photos'], auth()->user());
        Cache::forget($this->previewKey);
        $this->previewKey = null;
    }

    public function downloadReport()
    {
        abort_unless(static::canAccess(), 403);

        return response()->streamDownload(function () {
            echo json_encode(['generated_at' => now()->toIso8601String(), 'preview' => $this->preview,
                'results' => $this->results], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        }, 'sahibinden-aktarim-raporu.json', ['Content-Type' => 'application/json']);
    }
}
