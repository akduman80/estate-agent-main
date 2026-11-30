# Parsel Araçları — 30 Kasım 2026

Başlangıç üretim commit'i: ae200f8147df242a84eba903e1315dd1346918e9.
Yedek commit'i: 6edf129 (Parsel araçları öncesi yedek).
Canlı dosya yedekleri: storage/app/private/parcel-tools-backups/20261130-before.

## Yükseklik aşaması

Aşama 6 veri kaynağı koşulu nedeniyle atlandı. Open-Meteo Elevation API,
90 m çözünürlüklü GLO-90 verisini sunuyor. Servisin ücretsiz erişimi ticari
kullanıma izin vermiyor; ticari erişim abonelik ve anahtar gerektiriyor.
Kullanıcı yalnız ücretsiz ve anahtarsız kaynaklara izin verdiği için API çağrısı
eklenmedi, rakım/eğim için sayı uydurulmadı. Panelde "veri yok" gösteriliyor.

Kaynaklar: https://open-meteo.com/en/pricing ve
https://open-meteo.com/en/docs/elevation-api (30 Kasım 2026 kontrolü).

## Katmanlar

Aşama 8 mevcut OSM normal harita / Esri World Imagery geçişini korur ve
Parsel Araçları içinden de aynı kontrollere erişim verir. Google Maps altlığı
eklenmedi. ÇŞİDB e-Plan ve Osmaniye Belediyesi kaynakları incelendi; ücretsiz,
anahtarsız ve üçüncü taraf uygulamada yeniden kullanımı doğrulanmış resmî WMS/WMTS
imar katmanı bulunamadı. İmar alt katmanı atlandı; panelde veri yok yazıyor.
Kaynak: https://cbs.csb.gov.tr/e-plan-otomasyon-sistemleri-i-102080.

## Doğrulama ve yayın

- Her aşama ayrı commit ile kaydedildi; 6. aşamanın atlama gerekçesi de ayrı commit'tir.
- Turf hesap testleri: elle kesim, alan korunumu, çevre/çizgi uzunluğu,
  geçersiz kesim, üç otomatik yön, 300 m² hedef, 2/3/4 eşit parça ve ±1 m²,
  OSM yol cephesi, çekmeler, boş yapı alanı, TAKS/KAKS ve yakınlık hesapları geçti.
- Fiyat PHP testi uygulamayı başlatmadan/veritabanına bağlanmadan 5/4/0 ilan,
  Türkçe konum adları, aritmetik ortalama ve il/ilçe ayrımını sınar.
- Chrome 390/768/1440 px: elle bölme, çizgi sürükleme (390 px gerçek dokunma
  olayları dahil), fiyat, otomatik bölme, yol kenarı seçme, çekmeler, çevre,
  katmanlar, PDF indirme ve temizleme geçti. JavaScript hatası/yatay taşma yok.
  Bu deterministik testlerde parsel ve dış servis yanıtları test verisidir.
- PDF'ler bir sayfa; PDF.js ile render edilerek Türkçe metinler, logo, çizim,
  değerler ve dipnot görsel olarak doğrulandı. PDF sunucuya gönderilmez.
- `npm run build -- --configLoader runner` başarılı. Üretimde mevcut SSH/Git
  bundle/ff-only yayın yöntemi kullanılır; migration çalıştırılmaz. Bağımsız
  dosyalar nedeniyle ana sitenin mevcut derlenmiş dosyaları korunur.
- Canlı yayın öncesi ana sayfa, ilan listesi, iki ilan detayı, giriş ekranı ve
  Projeler haritası HTTP 200 ve JavaScript hatasız açıldı. Gerçek hesapla giriş
  veya canlı kayıt yazma işlemi yapılmadı.

## Bu sürümde değişen kaynak dosyaları

- app/Http/Controllers/ParcelPriceController.php
- public/vendor/turf/LICENSE
- public/vendor/turf/turf.min.js
- public/zyd-map/parcel-geometry.js
- public/zyd-map/parcel-tools.css
- public/zyd-map/parcel-tools.js
- public/zyd-map/projects-explorer.js
- resources/views/projects/index.blade.php
- app/Http/Controllers/ProjectController.php
- tests/parcel-geometry.mjs
- tests/parcel-price.php
- docs/parcel-tools.md

EİDS kodu/ayarları, diğer entegrasyonlar, ilan yazma akışları ve veritabanı
tablolarında değişiklik yok. Yeni fiyat adresi yalnız mevcut yayımlanmış
ilanları okur; arsa/tarla, satılık, TRY, pozitif fiyat/alan ve açık konum
filtresi uygular. Ortalama gerçekleşmiş satış fiyatı değil, ilan fiyatıdır.

İlk yayın denemesinde rota önbelleğini yeniden üretmenin eski bir mobil rotayı
değiştireceği saptandı. Sürüm otomatik geri alındı; kaynaklar, bekleyen değişiklikler
ve gerçek rota listesi başlangıçla birebir eşleşti (61cb14cf). Bu nedenle yeni
rota eklenmedi; fiyat sorgusu mevcut Projeler kontrolcüsünde yalnız
`GET /projeler?parcel_tools_price=1&city=...&district=...&neighborhood=...`
isteğine JSON döndürür. İkinci yayında mevcut rota önbelleği korunur.

Canlı kontrolde ana sayfa, ilanlar, iki ilan detayı, giriş formu ve Projeler
HTTP 200/hatasız açıldı. Gerçek 3022/2 parselinde 300 m² bölme ve PDF geçti.
Ana Overpass sunucusu yanıt vermediği için ticari projelerde kullanıma da açık
ücretsiz/anahtarsız Private.coffee Overpass sunucusuna geçildi. Sorgular POST
ile gönderilir; oturumda son 10 sonuç tekrar sorgulamayı azaltmak için saklanır.
Hata/zaman aşımında Türkçe "veri yok" gösterilir.
Kaynak: https://wiki.openstreetmap.org/wiki/Overpass_API#Public_Overpass_API_instances.
