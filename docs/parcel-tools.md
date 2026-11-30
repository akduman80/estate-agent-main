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
