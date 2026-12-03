<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use ZipArchive;

/** Adapter for the owner-supplied December 2026 Turkish export schema. */
class SahibindenOfficialExport
{
    public function convert(array $rows, ?ZipArchive $zip): array
    {
        $media = [];
        if ($zip) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (str_ends_with($name, '/')) {
                    continue;
                }
                $basename = basename($name);
                if (isset($media[$basename])) {
                    $this->fail('Arşivde aynı isimli birden fazla dosya var.');
                }
                $media[$basename] = $name;
            }
        }

        return array_map(function ($row) use ($media) {
            if (! is_array($row) || ! is_array($row['Özellikler'] ?? null)) {
                $this->fail('Resmî ilan biçimi geçersiz.');
            }
            $properties = $row['Özellikler'];
            $categories = array_map('trim', explode(',', $row['Kategoriler'] ?? ''));
            $address = array_map('trim', explode(' / ', $row['Adres'] ?? '', 3));
            $location = array_map('trim', explode(',', $row['Konum'] ?? ''));
            if (count($address) < 2 || count($categories) < 3) {
                $this->fail('Adres veya kategori hiyerarşisi eksik.');
            }
            $price = trim((string) ($row['Fiyat'] ?? ''));
            if (! preg_match('/^(.*?)\s*(TL|₺|USD|EUR|GBP|\$|€|£)$/u', $price, $parts)) {
                $this->fail('Fiyat ve para birimi okunamadı.');
            }
            $currency = match ($parts[2]) {
                'TL', '₺' => 'TRY', '$' => 'USD', '€' => 'EUR', '£' => 'GBP', default => $parts[2]
            };
            $category = match ($categories[1]) {
                'Konut', 'İş Yeri' => $categories[3] ?? $categories[1],
                'Arsa' => ($properties['İmar Durumu'] ?? '') === 'Tarla' ? 'Tarla' : 'Arsa',
                default => $categories[1],
            };
            $warnings = ['Danışman bilgisi kaynak dosyada yok; elle eşleştirilmelidir.'];
            $sourceId = (string) ($row['İlan no'] ?? '');
            if (preg_match('/^[a-f0-9]{32}$/', $sourceId)) {
                $warnings[] = 'Kaynak kimlik 32 karakterlik koddur; sayısal ilan numarası dosyada bulunmuyor.';
            }
            $photos = [];
            if (! is_array($row['Aktif Görsel Listesi'] ?? [])) {
                $this->fail('Görsel listesi geçersiz.');
            }
            foreach ($row['Aktif Görsel Listesi'] ?? [] as $name) {
                if (! is_string($name) || basename($name) !== $name || ! isset($media[$name])) {
                    $this->fail('Kaynak fotoğraf arşivde bulunamadı.');
                }
                $photos[] = $media[$name];
            }
            if (! $photos) {
                $warnings[] = 'Kaynak ilanda fotoğraf yok; mevcut hedef fotoğrafları korunur.';
            }
            $videos = $row['Video Listesi'] ?? [];
            if (! is_array($videos)) {
                $this->fail('Video listesi geçersiz.');
            }
            $missingVideos = array_values(array_filter($videos, fn ($name) => ! is_string($name) || ! isset($media[$name])));
            if ($missingVideos) {
                $warnings[] = count($missingVideos).' video referansı var, dosyaları arşivde yok.';
            }
            // All original fields remain in the private source archive. Never map property/authority IDs to EİDS state.
            $ordinaryProperties = array_diff_key($properties, array_flip(['Taşınmaz Numarası', 'Yetki Belgesi Numarası']));
            $converted = [
                'source_id' => $sourceId, 'source_id_kind' => preg_match('/^\d+$/', $sourceId) ? 'listing_number' : 'opaque_export_id',
                'title' => $row['Başlık'] ?? '', 'description' => $row['Açıklama'] ?? '',
                'category' => $category, 'type' => $categories[2], 'currency' => $currency,
                'price' => $parts[1], 'city_id' => $address[0], 'district_id' => $address[1],
                'neighborhood_id' => $address[2] ?? null, 'address' => $row['Adres'],
                'photos' => $photos, 'source_properties' => $ordinaryProperties,
                'source_categories' => $categories, 'warnings' => $warnings, 'missing_videos' => $missingVideos,
            ];
            if (isset($categories[3]) && ! in_array($categories[1], ['Konut', 'İş Yeri'])) {
                $converted['subcategory'] = $categories[3];
            }
            if (count($location) === 2 && is_numeric($location[0]) && is_numeric($location[1])) {
                $converted['latitude'] = $location[0];
                $converted['longitude'] = $location[1];
            } else {
                $converted['warnings'][] = 'Geçerli koordinat bulunamadı.';
            }
            $fields = [
                'm² (Brüt)' => 'square_meters', 'm²' => 'square_meters', 'm² (Net)' => 'net_square_meters',
                'Oda Sayısı' => 'room_count', 'Isıtma' => 'heating_type', 'Bina Yaşı' => 'building_age',
                'Bulunduğu Kat' => 'floor_number', 'Kat Sayısı' => 'total_floors', 'Depozito (TL)' => 'deposit_price',
                'Aidat (TL)' => 'dues_price', 'Kullanım Durumu' => 'usage_status', 'Site Adı' => 'site_name',
                'İmar Durumu' => 'zoning_status', 'Tapu Durumu' => 'deed_status', 'Ada No' => 'block_number',
                'Parsel No' => 'parcel_number', 'Pafta No' => 'sheet_number', 'Kaks (Emsal)' => 'kaks_emsal',
                'Gabari' => 'gabari', 'Krediye Uygunluk' => 'credit_eligibility', 'Gayrimenkul Sahibi' => 'owner_nationality', 'Takas' => 'swap_option',
            ];
            foreach ($fields as $from => $to) {
                if (isset($properties[$from]) && $properties[$from] !== '') {
                    $converted[$to] = $properties[$from];
                }
            }
            // Tourism exports have separate indoor/outdoor areas; retain both without inventing a gross area.
            if (! isset($converted['square_meters'])) {
                $converted['warnings'][] = 'Brüt alan ayrı alanlara bölünmüş veya belirtilmemiş; kaynak özelliklerini kontrol edin.';
            }
            if (isset($properties['Eşyalı'])) {
                $converted['furniture_status'] = in_array($properties['Eşyalı'], ['true', 'Evet'], true) ? 'Eşyalı' : 'Eşyasız';
            }
            foreach (['Batı', 'Doğu', 'Güney', 'Kuzey'] as $facade) {
                if (($properties[$facade] ?? null) === 'Evet') {
                    $converted['facades'][] = $facade;
                }
            }

            return $converted;
        }, $rows);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['source' => $message]);
    }
}
