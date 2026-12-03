<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\AgentConsultant;
use App\Models\Listing;
use App\Models\SahibindenImportLink;
use App\Models\User;
use App\Support\ListingFormData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SahibindenImport
{
    private const FIELDS = ['title', 'description', 'price', 'currency', 'type', 'category',
        'city_id', 'district_id', 'neighborhood_id', 'mapped_address', 'square_meters',
        'net_square_meters', 'subcategory', 'room_count', 'heating_type', 'building_age',
        'furniture_status', 'floor_number', 'total_floors', 'usage_status', 'site_name',
        'zoning_status', 'deed_status', 'block_number', 'parcel_number', 'sheet_number',
        'kaks_emsal', 'gabari', 'credit_eligibility', 'swap_option', 'owner_nationality',
        'deposit_price', 'dues_price', 'latitude', 'longitude', 'facades', 'form_details'];

    public function authorize(User $actor): void
    {
        abort_unless($actor->role === UserRole::SUPERVISOR && $actor->isActive() && $actor->email_verified_at, 403);
    }

    public function preview(array $rows, array $assignments, User $actor, array $photoPaths = []): array
    {
        $this->authorize($actor);
        $seen = [];
        $report = [];
        $hasLinks = Schema::hasTable('sahibinden_import_links');
        foreach ($rows as $index => $row) {
            $row = app(SahibindenImportFile::class)->validate($row);
            $existing = $hasLinks ? Listing::query()->with('images')->whereIn('id', SahibindenImportLink::query()
                ->where('external_id', $row['external_id'])->select('listing_id'))->get() : collect();
            // Legacy matches are deliberately review-only. Never guess an owner or update a similar property.
            $candidates = Listing::query()->get()->filter(function ($l) use ($row) {
                $currentTitle = Str::slug($l->title);
                $sourceTitle = Str::slug($row['title']);
                $wordsA = array_unique(explode('-', $currentTitle));
                $wordsB = array_unique(explode('-', $sourceTitle));
                $shared = count(array_intersect($wordsA, $wordsB));
                $similarTitle = $l->city_id === $row['city_id'] && $l->type === $row['type']
                    && $l->category === $row['category']
                    && array_values(array_filter($wordsA, 'ctype_digit')) === array_values(array_filter($wordsB, 'ctype_digit'))
                    && min(strlen($currentTitle), strlen($sourceTitle)) >= 30
                    && (str_starts_with($currentTitle, $sourceTitle) || str_starts_with($sourceTitle, $currentTitle)
                        || $shared / max(1, count(array_unique([...$wordsA, ...$wordsB]))) >= .65);

                return $currentTitle === $sourceTitle || $similarTitle
                    || (! empty($row['block_number']) && ! empty($row['parcel_number'])
                        && $l->block_number === $row['block_number'] && $l->parcel_number === $row['parcel_number']
                        && $l->city_id === $row['city_id'] && $l->district_id === $row['district_id'])
                    || (! empty($row['mapped_address']) && ! empty($row['square_meters'])
                        && $l->mapped_address === $row['mapped_address']
                        && (string) $l->square_meters === (string) $row['square_meters']);
            })->values()->modelKeys();
            $match = $existing->count() === 1 ? $existing->first() : null;
            $state = isset($seen[$row['external_id']]) || $existing->count() > 1
                || ($hasLinks && ! $match && SahibindenImportLink::where('external_id', $row['external_id'])->exists()) ? 'duplicate'
                : ($match ? 'common' : ($candidates ? 'review' : 'new'));
            $seen[$row['external_id']] = true;
            $mapping = $assignments[$row['advisor']] ?? [];
            $assignmentError = null;
            try {
                $this->assignment($mapping, $actor);
            } catch (ValidationException $e) {
                $assignmentError = collect($e->errors())->flatten()->implode(' ');
            }
            $diff = [];
            if ($match) {
                foreach (self::FIELDS as $field) {
                    if (array_key_exists($field, $row) && (is_array($row[$field])
                        ? $row[$field] !== $match->$field : (string) $match->$field !== (string) $row[$field])) {
                        $diff[$field] = ['current' => $match->$field, 'source' => $row[$field]];
                    }
                }
                $diff['photos'] = $this->comparePhotos($row, $match, $photoPaths);
            }
            $report[] = ['index' => $index, 'external_id' => $row['external_id'], 'title' => $row['title'],
                'advisor' => $row['advisor'], 'state' => $state, 'listing_id' => $match?->id,
                'source_id_kind' => $row['source_id_kind'] ?? (ctype_digit($row['external_id']) ? 'listing_number' : 'opaque_export_id'),
                'warnings' => $row['warnings'] ?? [],
                'candidates' => $candidates, 'assignment_error' => $assignmentError,
                'candidate_stamps' => Listing::whereIn('id', $candidates)->with('images')->get()->mapWithKeys(fn ($l) => [$l->id => $this->stamp($l)])->all(),
                'source' => array_intersect_key($row, array_flip([...self::FIELDS, 'photos', 'features', 'source_url'])),
                'missing_photos' => array_values(array_diff($row['photos'], array_keys($photoPaths))),
                'differences' => $diff, 'stamp' => $match ? $this->stamp($match) : null];
        }

        return $report;
    }

    /** Each row commits independently. A retry rechecks the source ID under a database lock. */
    public function execute(array $rows, array $assignments, array $choices, array $preview, array $photoPaths, User $actor): array
    {
        $this->authorize($actor);
        $results = [];
        foreach ($choices as $index => $choice) {
            if (! in_array($choice['action'] ?? '', ['create', 'update', 'link'], true)) {
                continue;
            }
            $createdPaths = [];
            try {
                $results[] = DB::transaction(function () use ($index, $choice, $rows, $assignments, $preview, $photoPaths, $actor, &$createdPaths) {
                    // All import writers use the same durable lock row, independent of cache driver and actor.
                    User::query()->orderBy('id')->lockForUpdate()->firstOrFail();
                    $row = app(SahibindenImportFile::class)->validate($rows[$index] ?? null);
                    [$owner, $advisor] = $this->assignment($assignments[$row['advisor']] ?? [], $actor);
                    $fresh = $this->preview([$row], $assignments, $actor)[0];
                    $before = $preview[$index] ?? [];
                    $new = $choice['action'] === 'create';
                    $link = $choice['action'] === 'link';
                    if (($new && $fresh['state'] !== 'new') || ($link && $fresh['state'] !== 'review')
                        || (! $new && ! $link && $fresh['state'] !== 'common')
                        || ($fresh['stamp'] !== ($before['stamp'] ?? null))
                        || $fresh['external_id'] !== ($before['external_id'] ?? null)) {
                        $this->fail('Eşleşme değişti veya olası mükerrer var. Yeniden önizleyin.');
                    }
                    $listing = $new ? new Listing : Listing::query()->lockForUpdate()->findOrFail($link ? ($choice['listing_id'] ?? 0) : $fresh['listing_id']);
                    if ($link && (! in_array($listing->id, $fresh['candidates'], true)
                        || ($before['candidate_stamps'][$listing->id] ?? null) !== $this->stamp($listing->load('images'))
                        || SahibindenImportLink::where('listing_id', $listing->id)->exists())) {
                        $this->fail('Mevcut ilan eşleştirmesi doğrulanamadı. Yeniden önizleyin.');
                    }
                    if (! $new && ! $link && ($listing->publication_status !== 'draft' || $listing->published_at || $listing->is_active
                        || $listing->eids_status === 'verified')) {
                        $this->fail('Mevcut ilanın doğrudan güncellenmesi engellendi. Yalnız hiç yayınlanmamış taslaklar güncellenebilir.');
                    }
                    if (! $new && ($listing->user_id !== $owner->id || $listing->created_by_id !== $advisor->id)) {
                        $this->fail('Danışman/sahip eşleştirmesi mevcut ilanla uyuşmuyor.');
                    }
                    $paths = [];
                    if ($new || (! $link && in_array('photos', $choice['fields'] ?? [], true))) {
                        foreach ($row['photos'] as $name) {
                            if (! isset($photoPaths[$name])) {
                                $this->fail('Eksik fotoğraf: '.$name.'. Tüm fotoğrafları yükleyin.');
                            }
                            $paths[] = $photoPaths[$name];
                        }
                        if (count(array_unique(array_map('serialize', $paths))) !== count($paths)) {
                            $this->fail('Tekrarlanan fotoğraf dosyası.');
                        }
                    }
                    $audit = 'sahibinden-imports/'.Str::uuid().'.json';
                    $snapshot = $new ? null : ['listing' => $listing->getRawOriginal(), 'images' => $listing->images()->get()->toArray()];
                    // Backup must succeed before changing any row; stored on the private local disk, never public R2.
                    if (! Storage::disk('local')->put($audit, json_encode(['actor' => $actor->id, 'at' => now()->toIso8601String(),
                        'source' => $row, 'choice' => $choice, 'before' => $snapshot], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))) {
                        $this->fail('Özel yedek kaydedilemedi.');
                    }
                    if ($new) {
                        $data = array_intersect_key($row, array_flip(self::FIELDS));
                        foreach ($data as $field => $value) {
                            if (! in_array($field, ['facades', 'form_details'], true)
                                && ! is_scalar($value) && $value !== null) {
                                $this->fail('İlan alanı düz metin/sayı olmalıdır.');
                            }
                        }
                        $data = ListingFormData::validate($data, true);
                        $listing->fill($data);
                        $listing->fill(['user_id' => $owner->id, 'created_by_id' => $advisor->id,
                            'business_profile_id' => $owner->businessProfile?->id,
                            'source_type' => $owner->role === UserRole::AGENT ? 'real_estate_office' : 'zydemlak',
                            'from_who' => $owner->role === UserRole::AGENT ? 'Emlak Ofisinden' : 'ZYDEMLAK',
                            'slug' => Str::slug($row['title']).'-'.Str::uuid(), 'is_active' => false, 'publication_status' => 'draft']);
                        $listing->extra_fields = collect($row['features'] ?? [])->map(function ($value, $key) {
                            return ['ad' => Str::limit((string) $key, 100, ''),
                                'deger' => e(is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE))];
                        })->values()->all();
                    } elseif (! $link) {
                        $fields = $choice['fields'] ?? [];
                        if (! $fields || array_diff($fields, ['price', 'description', 'photos'])) {
                            $this->fail('Yalnız seçilen fiyat, açıklama ve ek fotoğraflar güncellenebilir.');
                        }
                        foreach (array_intersect($fields, ['price', 'description']) as $field) {
                            $listing->$field = $row[$field];
                        }
                    }
                    // Normal model observers and existing publication policy remain in charge.
                    if (! $link) {
                        $listing->save();
                    }
                    SahibindenImportLink::updateOrCreate(['external_id' => $row['external_id']], [
                        'listing_id' => $listing->id, 'actor_id' => $actor->id, 'advisor' => $row['advisor'],
                        'source_payload' => $row, 'audit_path' => $audit,
                    ]);
                    if ($paths) {
                        $paths = array_map(function ($path) use ($actor, &$createdPaths) {
                            if (is_string($path)) {
                                return $path;
                            }
                            if (! is_array($path) || ! str_starts_with($path['private_path'] ?? '', 'sahibinden-import-staging/')
                                || str_contains($path['private_path'], '..') || ! in_array($path['extension'] ?? '', ['jpg', 'png', 'webp'], true)) {
                                $this->fail('Özel fotoğraf hazırlığı doğrulanamadı.');
                            }
                            $bytes = Storage::disk('local')->get($path['private_path']);
                            if (! is_string($bytes) || hash('sha256', $bytes) !== $path['sha256']) {
                                $this->fail('Fotoğraf içeriği değişti veya eksik.');
                            }
                            $target = 'listings/images/'.$actor->id.'/'.Str::uuid().'.'.$path['extension'];
                            $createdPaths[] = $target;
                            if (! Storage::disk('public')->put($target, $bytes)) {
                                $this->fail('Fotoğraf medya diskine yazılamadı.');
                            }

                            return $target;
                        }, $paths);
                        app(ListingMediaService::class)->syncImages($listing, array_values(array_unique([
                            ...$listing->images()->pluck('image_path')->all(), ...$paths,
                        ])));
                    }
                    $result = ['external_id' => $row['external_id'], 'listing_id' => $listing->id,
                        'advisor' => $row['advisor'], 'result' => $new ? 'created_draft' : ($link ? 'linked_existing' : 'updated_draft'), 'audit' => $audit];
                    if (! Storage::disk('local')->put(str_replace('.json', '-result.json', $audit), json_encode($result, JSON_THROW_ON_ERROR))) {
                        $this->fail('Sonuç raporu kaydedilemedi.');
                    }

                    return $result;
                });
            } catch (ValidationException $e) {
                foreach ($createdPaths as $path) {
                    app(ListingMediaService::class)->deleteUnusedFile($path);
                }
                $results[] = ['index' => $index, 'external_id' => $rows[$index]['external_id'] ?? null,
                    'result' => 'failed', 'reason' => collect($e->errors())->flatten()->implode(' ')];
            } catch (\Throwable $e) {
                foreach ($createdPaths as $path) {
                    app(ListingMediaService::class)->deleteUnusedFile($path);
                }
                report($e);
                $results[] = ['index' => $index, 'external_id' => $rows[$index]['external_id'] ?? null,
                    'result' => 'failed', 'reason' => 'İşlem geri alındı; sunucu günlüğünü kontrol edin.'];
            }
        }

        return $results;
    }

    private function assignment(array $mapping, User $actor): array
    {
        $owner = User::find($mapping['owner_id'] ?? null);
        $advisor = User::find($mapping['advisor_id'] ?? null);
        if (! $owner || ! $advisor || ! $owner->isActive() || ! $advisor->isActive()
            || ! $owner->email_verified_at || ! $advisor->email_verified_at
            || ! ($owner->role === UserRole::AGENT || ($owner->id === $actor->id && $owner->role === UserRole::SUPERVISOR))) {
            $this->fail('Aktif emlakçı hesabı ve danışman seçin.');
        }
        if ($advisor->id !== $owner->id && ($advisor->role !== UserRole::CONSULTANT || ! AgentConsultant::query()
            ->where('agent_id', $owner->id)->where('consultant_id', $advisor->id)->where('status', 'active')->exists())) {
            $this->fail('Danışmanın emlakçıyla aktif bağlantısı bulunamadı.');
        }

        return [$owner, $advisor];
    }

    private function stamp(Listing $listing): string
    {
        return hash('sha256', json_encode([$listing->getRawOriginal(), $listing->images->toArray()], JSON_THROW_ON_ERROR));
    }

    private function comparePhotos(array $row, Listing $listing, array $paths): array
    {
        $result = ['current_count' => $listing->images->count(), 'source_count' => count($row['photos']),
            'comparison' => 'İçerik eşitliği doğrulanmadı; özgün fotoğraf dosyaları gerekli.'];
        if (array_diff($row['photos'], array_keys($paths))) {
            return $result;
        }
        try {
            $current = $listing->images->map(fn ($image) => $this->photoHash($image->image_path))->all();
            $source = array_map(function ($name) use ($paths) {
                $path = $paths[$name];

                return is_array($path) ? ($path['sha256'] ?? throw new \RuntimeException('Missing source hash')) : $this->photoHash($path);
            }, $row['photos']);
            $result['comparison'] = $current === $source ? 'Aynı içerik ve sıra (SHA-256)' : 'Fotoğraf içeriği veya sırası farklı (SHA-256)';
            $result['source_hashes'] = $source;
            $result['current_hashes'] = $current;
        } catch (\Throwable) {
            $result['comparison'] = 'Fotoğraflar okunamadı; içerik karşılaştırması yapılamadı.';
        }

        return $result;
    }

    private function photoHash(string $path): string
    {
        if (str_contains($path, '..') || ! str_starts_with($path, 'listings/')) {
            throw new \RuntimeException('Invalid media path');
        }
        $stream = Storage::disk('public')->readStream($path);
        if (! is_resource($stream)) {
            throw new \RuntimeException('Missing media');
        }
        try {
            $hash = hash_init('sha256');
            hash_update_stream($hash, $stream);

            return hash_final($hash);
        } finally {
            fclose($stream);
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['import' => $message]);
    }
}
