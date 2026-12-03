<?php

namespace App\Services;

use App\Support\ListingCategories;
use App\Support\ListingFormData;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Explicit interchange schema; never scrapes or requests a source website. */
class SahibindenImportFile
{
    public function parsePath(string $path, string $extension): array
    {
        if (strtolower($extension) !== 'zip') {
            if (! is_file($path) || filesize($path) > 5 * 1024 * 1024) {
                $this->fail('Veri dosyası en fazla 5 MB olabilir.');
            }

            return ['rows' => $this->parse(file_get_contents($path), $extension), 'photos' => []];
        }
        if (! is_file($path) || filesize($path) > 200 * 1024 * 1024) {
            $this->fail('Arşiv en fazla 200 MB olabilir.');
        }
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            $this->fail('ZIP açılamadı.');
        }
        try {
            if ($zip->numFiles > 2000) {
                $this->fail('Arşivde çok fazla dosya var.');
            }
            $total = 0;
            $names = [];
            $manifests = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                $name = $entry['name'];
                if (str_contains($name, '\\') || str_starts_with($name, '/') || preg_match('~(^|/)\.\.(/|$)|:|\x00~', $name)
                    || isset($names[$name])) {
                    $this->fail('Güvensiz veya tekrarlanan arşiv yolu.');
                }
                $names[$name] = true;
                $total += $entry['size'];
                if ($entry['size'] > 20 * 1024 * 1024 || $total > 500 * 1024 * 1024) {
                    $this->fail('Açılmış arşiv boyutu sınırı aşıldı.');
                }
                if (preg_match('/^ilanBilgileri_[0-9_]+\.json$/u', $name)) {
                    $manifests[] = $name;
                }
            }
            if (count($manifests) !== 1) {
                $this->fail('Arşivde tek resmî ilanBilgileri_TARIH.json gerekli.');
            }
            $json = $zip->getFromName($manifests[0]);
            if (! is_string($json) || strlen($json) > 5 * 1024 * 1024) {
                $this->fail('İlan JSON dosyası boyutu geçersiz.');
            }
            try {
                $raw = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $this->fail('Arşiv JSON biçimi geçersiz.');
            }
            if (isset($raw['İlan Listesi'])) {
                $raw = $raw['İlan Listesi'];
            }
            if (! is_array($raw) || ! array_is_list($raw) || count($raw) < 1 || count($raw) > 100) {
                $this->fail('1–100 kaynak ilan gerekli.');
            }
            $converted = app(SahibindenOfficialExport::class)->convert($raw, $zip);
            $rows = [];
            $photos = [];
            $directory = 'sahibinden-import-staging/'.Str::uuid();
            foreach ($converted as $row) {
                foreach ($row['photos'] as $entry) {
                    $name = basename($entry);
                    if (isset($photos[$name])) {
                        continue;
                    }
                    $bytes = $zip->getFromName($entry);
                    $size = is_string($bytes) ? @getimagesizefromstring($bytes) : false;
                    if (! $size || strlen($bytes) > 15360 * 1024 || $size[0] * $size[1] > 24000000
                        || ! in_array($size['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
                        $this->fail('Geçersiz fotoğraf: '.$name);
                    }
                    $private = $directory.'/'.hash('sha256', $entry).'.bin';
                    if (! Storage::disk('local')->put($private, $bytes)) {
                        $this->fail('Özel fotoğraf hazırlığı başarısız.');
                    }
                    $photos[$name] = ['private_path' => $private, 'sha256' => hash('sha256', $bytes),
                        'extension' => match ($size['mime']) {
                            'image/png' => 'png', 'image/webp' => 'webp', default => 'jpg'
                        }];
                }
                $row['external_id'] = $row['source_id'];
                $row['advisor'] = trim($row['consultant'] ?? '') ?: 'Kaynakta belirtilmemiş';
                $row['mapped_address'] = $row['address'] ?? null;
                $row['features'] = $row['source_properties'] ?? [];
                $row['photos'] = array_map('basename', $row['photos']);
                foreach (['price', 'square_meters', 'net_square_meters', 'deposit_price', 'dues_price'] as $field) {
                    if (isset($row[$field])) {
                        $row[$field] = ListingFormData::decimal($row[$field]);
                    }
                }
                $rows[] = $this->validate($row);
            }

            return ['rows' => $rows, 'photos' => $photos];
        } finally {
            $zip->close();
        }
    }

    public function parse(string $contents, string $extension): array
    {
        if (strlen($contents) > 5 * 1024 * 1024) {
            $this->fail('Dosya en fazla 5 MB olabilir.');
        }
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        try {
            $rows = match (strtolower($extension)) {
                'json' => json_decode($contents, true, 64, JSON_THROW_ON_ERROR),
                'csv' => $this->csv($contents),
                'xml' => $this->xml($contents),
                default => $this->fail('JSON, CSV veya XML kullanın.'),
            };
        } catch (\JsonException|\ValueError $e) {
            $this->fail('Dosya biçimi geçersiz.');
        }
        if (isset($rows['listings'])) {
            $rows = $rows['listings'];
        }
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) < 1 || count($rows) > 100) {
            $this->fail('1–100 ilan içeren listings dizisi bekleniyor.');
        }

        return array_map(fn ($row) => $this->validate($row), $rows);
    }

    public function validate(mixed $row): array
    {
        if (! is_array($row)) {
            $this->fail('Her ilan bir nesne olmalıdır.');
        }
        $row['external_id'] = (string) ($row['external_id'] ?? '');
        $row['features'] ??= [];
        Validator::make($row, [
            'external_id' => ['required', 'regex:/^(?:[0-9]{5,20}|[a-f0-9]{32})$/'],
            'title' => 'required|string|max:255', 'description' => 'required|string|max:100000',
            'price' => ['required', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'currency' => 'required|in:TRY,USD,EUR,GBP',
            'type' => 'required|string|max:100', 'category' => 'required|string|max:100',
            'city_id' => 'required|string|max:255', 'district_id' => 'required|string|max:255',
            'neighborhood_id' => 'nullable|string|max:255', 'mapped_address' => 'nullable|string|max:2000',
            'square_meters' => 'nullable|numeric|min:0|max:99999999.99',
            'net_square_meters' => 'nullable|numeric|min:0|max:99999999.99|lte:square_meters',
            'advisor' => 'required|string|max:255', 'photos' => 'present|array|max:35',
            'photos.*' => ['required', 'string', 'max:255', 'regex:/^[^\/\\\\\x00]+\.(jpg|jpeg|png|webp)$/i'],
            'features' => 'sometimes|array', 'source_url' => 'nullable|url:https|max:2000',
            'latitude' => 'nullable|numeric|between:-90,90|required_with:longitude',
            'longitude' => 'nullable|numeric|between:-180,180|required_with:latitude',
            'facades' => 'sometimes|array|max:8', 'facades.*' => 'string|max:100',
            'form_details' => 'sometimes|array',
        ])->validate();
        if (! in_array($row['category'], array_merge(...array_values(array_map('array_keys', ListingCategories::options()))), true)
            || ! array_key_exists($row['type'], ListingCategories::types($row['category']))) {
            $this->fail('Kategori ve işlem türünü mevcut ilan seçenekleriyle eşleştirin.');
        }

        // Preserve unmapped source values privately; security/publication fields are never assigned.
        return $row;
    }

    private function csv(string $contents): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);
        try {
            $headers = fgetcsv($stream, 0, ',', '"', '');
            if (! $headers || count(array_unique($headers)) !== count($headers)) {
                $this->fail('CSV başlıkları geçersiz.');
            }
            $rows = [];
            while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count($headers)) {
                    $this->fail('CSV sütun sayısı eşleşmiyor.');
                }
                $row = array_combine($headers, $values);
                foreach (['photos', 'features'] as $field) {
                    $row[$field] = json_decode($row[$field] ?? '[]', true, 32, JSON_THROW_ON_ERROR);
                }
                $rows[] = $row;
                if (count($rows) > 100) {
                    $this->fail('En fazla 100 ilan yükleyin.');
                }
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private function xml(string $contents): array
    {
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $contents)) {
            $this->fail('XML varlıkları desteklenmez.');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($contents, \SimpleXMLElement::class, LIBXML_NONET);
            if (! $xml || $xml->getName() !== 'listings') {
                $this->fail('XML kökü listings olmalıdır.');
            }
            $rows = [];
            foreach ($xml->listing as $listing) {
                $row = [];
                foreach ($listing->children() as $key => $value) {
                    if ($key === 'photos') {
                        $row[$key] = array_map('strval', iterator_to_array($value->photo, false));
                    } elseif ($key === 'features') {
                        $row[$key] = json_decode((string) $value, true, 32, JSON_THROW_ON_ERROR);
                    } else {
                        $row[$key] = (string) $value;
                    }
                }
                $row['photos'] ??= [];
                $rows[] = $row;
                if (count($rows) > 100) {
                    $this->fail('En fazla 100 ilan yükleyin.');
                }
            }

            return $rows;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['source' => $message]);
    }
}
