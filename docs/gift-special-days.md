# Hediye Mağazası — 365 Gün Özel Günler ve Hediyeler

20 Kasım 2026. Yerel geliştirme; canlıya gönderilmedi.

## Korunan alanlar ve yedek

Çalışma, `output/special-days-work` adlı bağımsız klonda, `feature/gift-special-days` dalında hazırlandı. Başlangıç sürümü: `5aa47b59464c49823909c38f29adb159beb21a2b`. Bu sürümdeki Hediye Mağazası HTML’i, canlıdan 20 Kasım’da salt okunur indirilen HTML ile birebir eşleşti. Bu eşleşme tüm üretim deposunun güncel commit’ini doğruladığımız anlamına gelmez; yayın öncesinde üretim HEAD’i ayrıca kontrol edilmelidir.

Başlangıç mağazası ve çalışma alanının mevcut durumu `output/special-days-backup-20261120` altında saklandı. Eski yerel mağaza dosyası, diğer bekleyen değişiklikler ve ana çalışma dalı korunmuştur.

Mevcut mağaza dosyasına yalnız modülü çağıran üç satır eklendi. Bu satırlar çıkarıldığında dosya, indirilen canlı mağazayla byte düzeyinde aynıdır. Ana sayfa, logo, menüler, ürünler, fiyatlar ve iki mevcut WhatsApp bağlantısı korunmuştur. Yeni WhatsApp düğmesi eklenmemiştir. EİDS kodları, ayarları, akışları, rotaları ve veri yapıları değiştirilmemiştir. Migration yoktur.

## İşleyiş

- 38 sabit gün, iki hesaplanan aile günü, 13 dinî gün/dönem şablonu ve iki yıl boyu hediye şablonu: toplam 55 tanım.
- Türkiye saat dilimi (`Europe/Istanbul`); varsayılan başlangıç 15 gün önce, bitiş özel günün veya çok günlük dönemin son günü.
- Anneler Günü mayısın ikinci, Babalar Günü haziranın üçüncü pazarıdır.
- Aynı özel gün aynı miladi yılda iki kez gerçekleşebilir. 2027’de iki Miraç Kandili ve 2028’de iki Berat Kandili ayrı tutulur.
- Beş saniyelik otomatik geçiş, yazı/ürün animasyonları, önceki/sonraki ve durdurma düğmeleri vardır. Süre yönetimden 3–30 saniye aralığında değiştirilebilir.
- Hareket azaltma tercihi otomatik duraklatır. Sekme veya reklam görünür değilken geçiş ve video oynatımı durur.
- Açık bırakılmış sayfa Türkiye’de tarih değiştiğinde 30 saniye içinde yeniden hesaplanır.
- Tarihi geçen reklam kalkar. Uygun dönem yoksa doğum günü ve evlilik yıl dönümü tasarımları kullanılır. Daha uzak tarihli özel günler 15 günlük pencereden önce reklam olarak yayınlanmaz.
- Anma günlerinde diğer ticari reklamlar kapanır. Yönetici, sonradan ilan edilen millî yas için başlangıç/bitiş aralığı tanımlar. Yas kararları için doğrulanmamış bir haber taraması yapılmaz.
- Takvimdeki bir günün önizlemesi yayın takvimini değiştirmez. Kamusal anma/yas görünümünde ticari önizleme de engellenir.
- Mevcut ürünler gösterilir; yeni fiyat, stok, indirim veya kampanya üretilmez. Osmaniye içi elden teslim, peşin ödeme ve kargo olmaması belirtilir.

## Yönetici kullanımı

Mevcut admin panelinde **İçerik → Özel Günler ve Reklam Yönetimi**, URL: `/admin/manage-gift-occasions`.

Mevcut yetkilendirme korunur: aktif, e-postası doğrulanmış supervisor hesabı gerekir. Özel gün ekleme, metin/tema/ürün seçimi, aktif/pasif yapma, takvim kuralı, tarih aralığı ve geçiş süresi aynı ekrandadır. Kayıtların göz simgesi tek reklamın taslağını önizler; alttaki düğme tüm taslak takvimi önizler. Önizleme ayarları yayınlamaz.

JPG, PNG ve WebP yüklemeleri en fazla 1600 × 1200 sınırında WebP’ye dönüştürülür. Sessiz, otomatik ve döngüde MP4 oynatma desteklenir. Dosya sınırı mevcut PHP yükleme sınırlarından ve 20 MB uygulama tavanından küçük olanıdır; yöneticiye gerçek sınır gösterilir. Üretim ön kontrolünde PHP yükleme sınırı 2 MB olarak doğrulandı; ortak sunucu ayarı değiştirilmez. Medyada kaynak/lisans açıklaması zorunludur. Dosyalar yalnız bu modüle özel yerel `gift_occasions` diskinin `gift-occasions/` dizininde tutulur. Mevcut `public` diskinin R2 yapılandırması değiştirilmez. Uzak medya URL’si ve SVG yüklemesi kabul edilmez. Kullanılmayan yüklemeler otomatik silinmez; başka kaydın medyası kaybolmaz.

Ayarlar mevcut `settings` tablosunda yalnız `gift_occasions_v1` anahtarında tutulur. Kaydetme diğer ayarları değiştirmez. Eşzamanlı düzenlemede eski sürümün yeni kaydı ezmesi engellenir.

## Dinî takvim güncellemesi

2026–2028 Diyanet takvimleri kaynak URL ve kontrol tarihiyle projeye eklenmiştir. Sayfa açılırken dış HTTP isteği yapılmaz. Doğrulanmış yerel veri kullanılır.

`gifts:refresh-religious-calendar` komutu mevcut yıl ve sonraki iki yılı yalnız `vakithesaplama.diyanet.gov.tr` üzerinden alır. Yıl sayfalarının resmî `icerik.php` bağlantılarını izler; beklenen günleri, geçerli tarihleri ve Ramazan’ın 29/30 günlük süresini doğrular. Kaynak erişilemezse veya biçim değişirse önceki veri korunur. Bilinmeyen yılın dinî tarihi tahmin edilmez; takvimde eksik yıl bilgisi gösterilir.

Üretim ön kontrolünde genel Laravel scheduler cron’u bulunmadığından yalnız bu komutu çalıştıran `estate-agent-gift-calendar.timer` kullanılır. Her gün Türkiye saatiyle 03.20’de çalışır; sunucu kapalıyken kaçırılmış çalışmayı açılışta telafi eder. Genel `schedule:run` etkinleştirilmez; EİDS zamanlanmış görevinin çalışma biçimi değiştirilmez. Tanımlar `scripts/systemd/estate-agent-gift-calendar.{service,timer}` içindedir. Komut `www-data` hesabıyla çalışır ve yalnız kendi yerel takvim dosyasını günceller. Çalıştırma/kontrol:

```sh
php artisan gifts:refresh-religious-calendar
systemctl status estate-agent-gift-calendar.timer
```

Güncellenen dosya: `storage/app/private/gift-occasions/religious.json`. Kaynak dosyasından ayrı tutulur ve atomik olarak değiştirilir. Resmî tabloların yalnız tarih bilgilerini içeren test örnekleri `tests/Fixtures/diyanet-*.html` içindedir. Kandil gecesi iki miladi günle yazıldığında gecenin başladığı gün kullanılır.

## Görseller ve kaynaklar

Yedi arka plan özgün SVG çizimidir; dağıtımda optimize WebP sürümleri kullanılır. Dokuz ürün görseli mevcut mağaza fotoğraflarından alınarak yerel WebP’ye dönüştürüldü. Yeni üçüncü taraf fotoğrafı veya uzak görsel bağlantısı eklenmedi. Mevcut fotoğrafların hak/provenans durumu aynen korunur; bu çalışma onlar için ayrıca doğrulanmış bir stok fotoğraf lisansı iddia etmez.

Dosya bazında kaynak/lisans kaydı: `public/images/gift-occasions/sources.json`. SVG kaynakları da projededir. Üretim komutu, derleme sırasında kullanılan `@napi-rs/canvas` kurulumunun dizinini alır; sunucuya bu bağımlılığın kurulması gerekmez:

```sh
node scripts/generate-gift-occasion-assets.mjs /absolute/path/to/@napi-rs/canvas
```

Takvim kaynakları `config/gift_occasions.php` içindedir. Başlıca kaynaklar:

- Diyanet: https://vakithesaplama.diyanet.gov.tr/dinigunler.php?yil=2026
- Diyanet 2027: https://vakithesaplama.diyanet.gov.tr/icerik.php?icerik=154
- Diyanet 2028: https://vakithesaplama.diyanet.gov.tr/icerik.php?icerik=185
- MEB belirli günler: https://aksu07.meb.gov.tr/meb_iys_dosyalar/2024_05/09101001_belirli_gunler_haftalar.pdf
- Osmaniye tarihi: https://osmaniye.ktb.gov.tr/TR-60788/tarihce.html
- Aile Bakanlığı: https://www.aile.gov.tr/media/144218/sosyal-kalkinma-takvimi.pdf
- UNESCO Türkiye: https://www.unesco.org.tr/Home/Page/1910?slug=UNESCO-TARAFINDAN-%C4%B0LAN-ED%C4%B0LEN-G%C3%9CNLER
- Sağlık Bakanlığı hemşirelik ve diş hekimliği sayfaları ilgili kayıtlarda bağlantılıdır.

## Doğrulama ve yayın sınırı

Üretim derlemesi (`npm run build`), Blade derlemesi, PHP sözdizimi ve modülün PHPUnit/Livewire testleri çalıştırılmıştır. Beş genişlikte (320, 390, 768, 1280, 1920) Chromium testleri; taşma, kırık görsel, JS hatası, geçiş, durdurma, elle geçiş, takvim önizlemesi, ABD saat dilimindeki tarayıcıda Türkiye tarihinin kullanılması, gece yarısında otomatik kaldırma ve anma görünümünü kontrol eder. Görseller `output/special-days-qa` altında saklanır.

Sonuç: 10 işlev testi / 106 doğrulama ve ayrı MP4 yükleme testi / 8 doğrulama başarılıdır; toplam 11 test, 114 doğrulama. Çevrimdışı HTML önizlemesi de Chromium’da açılarak takvim etkileşimi ve görselleri doğrulandı.

Gerçek Diyanet güncelleme komutu izole yerelde 2026–2028 verilerini başarıyla aldı. Yerel PHP’nin eski CA dosyası yolu test komutuna verilen güvenilir CA deposuyla aşıldı; uygulamada SSL doğrulaması kapatılmadı ve sunucu ayarı değiştirilmedi.

Özgün bir tuval animasyonu MP4 olarak üretildi; yerel Chromium’da sessiz otomatik oynatma, döngü, durdurma ve devam etme doğrulandı. Aynı özgün video `tests/Fixtures/gift-original-video.mp4` yükleme testinde kullanılır; bu test görselinin ticari kullanım hakkı proje sahibine aittir. Gerçek bir işletme videosunun sunucuda yüklenmesi ve farklı cihazlarda codec oynatımı canlıda henüz doğrulanmamıştır. Fiziksel telefon/tablet testi yapılmadı; tarayıcı görünüm boyutları test edildi.

Canlıya yayın yapılmadı, push yapılmadı, üretim veritabanı veya sunucu ayarları değiştirilmedi. Yayın onayından sonra gerçek üretim checkout/branch/origin/HEAD, bekleyen değişiklikler, `public/storage`, mevcut scheduler ve migration durumu yeniden kontrol edilmelidir. Belgelenmiş genel `scripts/deploy.sh` migration çalıştırır; bu özellik migration gerektirmediğinden bekleyen ilgisiz migration varsa genel script körlemesine çalıştırılmamalıdır. Daha önce kullanılan kapsamı sınırlı SSH/VPS dağıtımı temel alınmalı; üretim build’i, script tamamlanma çıktısı ve cache-busting canlı UI doğrulaması yapılmalıdır. Yerel release kaynağı yeni bir hosting yolu oluşturmaz.

Değişen bütün kaynak ve görsellerin tam listesi: bu dosyanın yanındaki `gift-special-days-files.txt`.
