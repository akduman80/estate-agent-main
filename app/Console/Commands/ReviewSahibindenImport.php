<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Models\User;
use App\Services\SahibindenImport;
use App\Services\SahibindenImportFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Read-only database inspection; output is a private file, never listing writes. */
class ReviewSahibindenImport extends Command
{
    protected $signature = 'sahibinden:review {source? : İzinli JSON/CSV/XML dosya yolu} {--actor= : Yetkili supervisor ID} {--mapping= : Danışman eşleştirmesi JSON dosyası}';

    protected $description = 'Veritabanına yazmadan ilan envanteri, yedek dökümü ve aktarım karşılaştırması hazırlar';

    public function handle(SahibindenImport $service, SahibindenImportFile $parser): int
    {
        $actor = User::findOrFail($this->option('actor'));
        $service->authorize($actor);
        $source = $this->argument('source');
        $rows = $source ? $parser->parse(file_get_contents($source), pathinfo($source, PATHINFO_EXTENSION)) : [];
        $mappings = $this->option('mapping') ? json_decode(file_get_contents($this->option('mapping')), true, 64, JSON_THROW_ON_ERROR) : [];
        $inventory = Listing::query()->with('images')->orderBy('id')->get();
        $preview = $rows ? $service->preview($rows, $mappings, $actor) : [];
        $summary = ['database_listings' => $inventory->count(), 'source_rows' => count($rows),
            'source_unique' => count(array_unique(array_column($rows, 'external_id'))),
            'states' => collect($preview)->countBy('state')->all(),
            'by_advisor' => collect($preview)->countBy('advisor')->all(), 'database_writes' => 0];
        $report = ['at' => now()->toIso8601String(), 'summary' => $summary,
            'accounts' => User::query()->whereIn('role', ['supervisor', 'agent', 'consultant'])->get(['id', 'name', 'role', 'account_status'])->toArray(),
            'inventory' => $inventory->map(fn ($listing) => ['listing' => $listing->getRawOriginal(), 'images' => $listing->images->toArray()])->all(),
            'preview' => $preview];
        $path = 'sahibinden-reviews/'.Str::uuid().'.json';
        if (! Storage::disk('local')->put($path, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR))) {
            $this->error('Özel rapor kaydedilemedi.');

            return self::FAILURE;
        }
        $this->line(json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $this->info('Özel rapor ve ilan yedek dökümü: '.$path);
        $this->warn('Bu döküm tam veritabanı yedeği değildir. Yayın öncesinde mevcut üretim yedekleme yöntemiyle tam yedek alınmalıdır.');

        return self::SUCCESS;
    }
}
