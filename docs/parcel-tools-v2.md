# Parsel Araçları v2

Başlangıç üretim sürümü: `4a4375f06f4e153e4255571b4e16a1ad5b4100fa`.
Başlangıç yedek commit'i: `c05693578eb08da0600a070f0d892ddb6d8c2993` (Parsel araçları v2 öncesi yedek).
Canlı dosya yedeği: `storage/app/private/parcel-tools-backups/20261201-v2-before`.

1. 2–50 eşit parça, çok satırlı sabit alan + kalan adedi/alanı, artık parça, yön ve başlangıç kenarı. Alan doğruluğu ±1 m²; uygun olmayan geometride işlem reddedilir. P1… etiketleri, farklı renkler, alan/çevre/yol cephesi ve fiyat. PDF'te tüm parçalar okunabilir ek sayfalı tabloda yer alır. 100 = 50 + 5×10 geometri testi geçer.
2. Overpass: overpass-api.de → overpass.kumi.systems → overpass.private.coffee. Her istek en fazla 8 saniye, bağlantı 3 saniye; başarılı sonuçlar modüle özel dosya önbelleğinde 7 gün. Boş gerçek sonuç geçerlidir; hata/remark/zaman aşımı başarı sayılmaz. Kumi ve Private.coffee aynı işletmecinin altyapısını paylaşabilir.
3. SRTM GL1, 1 arc second (~30 m), EGM96; dört karo: N36E035, N36E036, N37E035, N37E036. Kapsam 35–37° E, 36–38° N. Dosyalar `storage/app/private/parcel-dem` altında; kaynak URL ve hashler `sources.json` içinde. Ortalama/min/maks ve merkezi farklarla eğim, parsel içi örnekler ve sınır noktalarından yaklaşık hesaplanır. Kapsam dışında/eksik veride “veri yok”. İstek sırasında dış API yok.
4. Admin menüsü → Bölge m² Fiyatları. Mevcut GET `/projeler?parcel_admin=prices` sayfası ve mevcut Livewire güncelleme adresi kullanılır; yeni rota/rota önbelleği oluşturulmaz. İl/ilçe/mahalle ve Arsa/Tarla eşleşir. En az beş uygun yayınlanmış TRY satılık ilan: ilan ortalaması; daha az: admin fiyatı ve “Ziyade Emlak bölge fiyatı”; hiçbiri yok: “yeterli veri yok”. Veri `storage/app/private/parcel-tools-v2/regions.json` içinde saklanır. Örnek fiyat eklenmez.
5. Yönetici Projeler haritasında parsel seçip JPG/PNG/PDF ilk sayfayı yükler. PDF ilk sayfa tarayıcıda rasterleştirilir; bütün görseller 1600 px sınırına getirilir, sunucu PNG olarak yeniden kodlar. Merkez/döndür/boyut tutamaçları ve saydamlık/yön/boyut kaydırıcıları vardır. Yerleşim il/ilçe/mahalle/ada/parsel anahtarıyla özel modül dosyasında saklanır. Ziyaretçi yalnız görür. Bilgi amaçlıdır, resmi imar durumu belediyeden teyit edilmelidir.

Yalnız aktif, e-postası doğrulanmış supervisor yazabilir. Her Livewire eyleminde yetki tekrar denetlenir; atomik yazma ve sürüm çakışması kontrolü uygulanır. Var olan veritabanı, tablolar, EİDS/diğer entegrasyonlar, ilan yazma akışları, ortam ayarları ve rota önbelleği değiştirilmez. Yeni tablo veya migration gerekmez. Gerçek admin fiyatı ve belediye planı yönetici tarafından sağlanır; örnekler canlıya kaydedilmez.

## Kontroller

- `node tests/parcel-geometry.mjs`
- `php tests/parcel-price.php`
- `php tests/parcel-elevation.php`
- `php tests/parcel-osm.php <laravel-kökü>`
- `php tests/parcel-region-prices.php <laravel-kökü>`
- `php tests/parcel-plan.php <laravel-kökü>`
- Gerçek Chrome 390/768/1440 px: mevcut araçlar, elle bölme/sürükleme, fiyat, karma bölme, 50 parça, 4 sayfalık PDF, yol/mesafe, çekmeler, altlıklar, PDF ilk sayfa yükleme, imar taşıma/döndürme/boyut/saydamlık ve ziyaretçi salt okunur görünümü. Deterministik tarayıcı testleri sentetik yanıtlar kullanır; sunucu kalıcılık ve yetki testleri özel geçici dizinlerde yürür.
- Gerçek Osmaniye/Yaverpaşa 3022/2: SRTM ortalama yaklaşık 114,3 m, min 113,3 m, maks 116,1 m, ortalama eğim %4,4. OSM sorguları gerçek sunucularda tekrar denenir; servisler aralıklı hata verebilir.
- Yayın mevcut SSH/VPS + Git bundle + ff-only yöntemidir. Üretimde build çalışır; mevcut compiled varlıklar ve rota cache hashleri korunur. Migration çalıştırılmaz. Başarısız doğrulamada yalnız bu sürüm ters patch ile geri alınır.

## Veri kaynakları

- SRTM resmi veri sayfası: https://www.usgs.gov/centers/eros/science/usgs-eros-archive-digital-elevation-shuttle-radar-topography-mission-srtm
- OpenTopography ücretsiz toplu arşiv: https://opentopography.s3.sdsc.edu/raster/SRTM_GL1/
- Kaynak gösterimi: NASA/NGA SRTM GL1 · USGS / OpenTopography.
- OSM sunucuları: https://wiki.openstreetmap.org/wiki/Overpass_API#Public_Overpass_API_instances
