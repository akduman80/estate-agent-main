# İlan süresi, yenileme ve otomatik silme

## Kurallar

- `config/listings.php`: `exempt_owner_ids = [1]` (kullanıcının kendi ZYDEMLAK admin hesabı), `exempt_office_ids = []`. Diğer yöneticiler otomatik muaf değildir. Muafiyet EİDS muafiyetinden bağımsızdır.
- Diğer ilanlar mevcut yönetici onayıyla yayına alındığında 30 gün süre kazanır. Projeler kapsam dışıdır.
- Süre bitince genel `published()` sorgusu anında ilanı gizler. Günlük görev durumu `expired`, `is_active=false`, `expired_at=işlem zamanı` yapar. Eski EİDS görevinin kapattığı, `expired_at` boş ilanlar bu sistem tarafından silinmez.
- Sahibi ve ilana atanmış aktif danışman, yayındaki veya bu sistem nedeniyle süresi dolmuş ilanı yenileyebilir. Güncel hesap, ofis onayı, kota ve mevcut EİDS yetkisi gerekir. İlk `published_at` ve resmî alanlar değişmez. Başka bir yöneticiye yenileme yetkisi verilmez.
- Yenileme anından 30 gün: `renewed_at` güncellenir, `renew_count` artar, `expired_at` temizlenir.
- `expired_at + 10 gün` dolunca yenileme kapanır ve günlük görev kalıcı siler. İlan dosyaları ve bu ilana bağlı mobil taslak kaydı temizlenir. EİDS istek denetim kayıtlarının mevcut `nullOnDelete` davranışı korunur; entegrasyon tablosu veya kodu değiştirilmez.
- Depolama hataları ilan başına loglanır; silme günlüğündeki dosya listesi sonraki çalışmada yeniden denenir. Başka ilan/projede kullanılan dosyalar ve varsayılan görseller silinmez.
- E-posta uyarıları: bitişe 3 gün, süre dolumu, silmeye 1 gün. Kayıtlar her ilan/yenileme dönemi/uyarı türü için tekildir. E-posta ayarları ve mevcut gönderim altyapısı değiştirilmez.

## İlk kurulum ve deneme

Üretim derlemesi, yedek ve yalnız ilgili dosyaların dağıtımı tamamlandıktan sonra:

```bash
cd /var/www/estate-agent
php artisan migrate:status --no-ansi
php artisan migrate --path=database/migrations/2026_11_29_000001_add_listing_lifecycle.php --force
php artisan optimize:clear
php artisan listings:initialize-lifecycle --dry-run
```

Deneme çıktısında yalnız muaf olmayan mevcut yayındaki ilanların `INITIALIZE` olarak listelendiğini kontrol edin. Kullanıcı 1'in ilanları bulunmamalı. Bu komut hiçbir kayıt değiştirmez.

```bash
php artisan listings:initialize-lifecycle
php artisan listings:lifecycle --dry-run
php artisan optimize
```

Başlangıç komutu tek sefer çalışır: mevcut yayındaki ilanlara **kurulum anından** 30 gün verir. Eski yayın tarihinden hesaplamaz. Yeniden çalıştırılması süreleri ileri atmaz. İlk `listings:lifecycle --dry-run` çıktısında `EXPIRE`/`DELETE` beklenmez.

İzleyen günlerde `listings:lifecycle --dry-run`, kapanacak ilanları `EXPIRE`, kalıcı silinecekleri `DELETE` olarak listeler. Dosya, bildirim, önbellek veya veritabanına yazmaz. Gerçek işlem:

```bash
php artisan listings:lifecycle
```

## Zamanlama

Laravel Scheduler tanımı `routes/console.php` içinde İstanbul saatiyle her gün 03:10'dur ve `withoutOverlapping` kullanır. Komutun kendisi de ortak cache kilidi alır.

Mevcut sunucuda uygulama Scheduler cron'u yoktu. Eski EİDS veya diğer görevlerin çalışma sıklığını değiştirmemek için yalnız yeni ilan komutu çalıştırılır. **Sunucu UTC ise** `/etc/cron.d/estate-agent-listing-lifecycle` içeriği:

```cron
10 0 * * * ziyadeemlak cd /var/www/estate-agent && /usr/bin/php artisan listings:lifecycle >> storage/logs/listing-lifecycle-cron.log 2>&1
```

Bu, Türkiye'de 03:10'a karşılık gelir. Kullanıcının kendi crontab'ında `ziyadeemlak` sütunu çıkarılır. Sunucu saat dilimi değişirse cron saati yeniden değerlendirilmelidir.

Zaten uygulama genelinde `schedule:run` kurulu olan başka ortamlarda ikinci cron eklemeyin; standart satır yeterlidir:

```cron
* * * * * cd /var/www/estate-agent && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

## Yeni endpoint'ler

- `GET /api/v1/listings/{id}/lifecycle`
- `POST /api/v1/listings/{id}/renew`

Yeni endpoint'ler mevcut web oturumu, sahiplik kontrolü, hız sınırı ve POST için CSRF doğrulaması kullanır. JSON'da süreler ve yenileme sayısı döner. **Mevcut mobil API yanıtları ve taslak aktarım anahtarlarının yetkisi değiştirilmemiştir.** Taslak aktarım anahtarı yayın/yenileme yetkisi vermez. Mobil istemci bu yeni uçları kullanmak için web oturumu/CSRF akışını ayrıca uygulamalıdır; mobil uygulama kodu bu işte değiştirilmemiştir.

## Kayıtlar ve doğrulama

- `listing_lifecycle_state`: tek seferlik başlatma tarihi.
- `listing_lifecycle_notices`: her dönemde gönderilmiş uyarılar.
- `listing_lifecycle_deletions`: ilan/sahip ID'si, başlık, yayın/bitiş/kapanma/silinme tarihleri, bekleyen dosya temizliği.
- Hatalar mevcut Laravel log kanalında `listing_lifecycle_failed` ve `listing_lifecycle_file_cleanup_failed` adlarıyla tutulur.
- EİDS servisleri/rotaları/tabloları, harita, ödeme, e-posta yapılandırması, AI asistan, mevcut mobil endpoint'ler ve `.env` değiştirilmez.

## Kaynak dosyaları

Değişenler: `config/listings.php`, `app/Models/Listing.php`, `app/Filament/Portal/Resources/ListingResource.php`, `routes/web.php`, `routes/console.php`.

Eklenenler:

- `database/migrations/2026_11_29_000001_add_listing_lifecycle.php`: süre alanları, indeksler, başlangıç/bildirim/silme kayıtları.
- `app/Observers/ListingLifecycleObserver.php`: mevcut yayın onayında süre başlatma.
- `app/Services/ListingLifecycleService.php`: muafiyet, yetki, yenileme ve kalan gün hesabı.
- `app/Services/ListingLifecycleDeletionService.php`: mevcut silme yolu, silme günlüğü ve dosya temizliği.
- `app/Console/Commands/InitializeListingLifecycle.php`: eski ilanları güvenli başlatma ve deneme.
- `app/Console/Commands/ProcessListingLifecycle.php`: günlük kapanma, silme ve bildirim görevi; deneme modu.
- `app/Http/Controllers/ListingRenewalController.php`, `routes/listing-lifecycle.php`: yeni süre ve yenileme uçları.
- `app/Notifications/ListingLifecycleNotification.php`: mevcut e-posta sistemiyle uyarı metinleri.
- `tests/Concerns/InteractsWithListingLifecycle.php`, `tests/Feature/ListingLifecycleTest.php`, `tests/Feature/ListingLifecycleRenewalTest.php`: süre, veri/dosya temizliği, projeler, EİDS sınırı, sahip/danışman yetkisi, CSRF, panel ve bildirim testleri.
- `docs/listing-lifecycle.md`: bu işletim belgesi.

Migration geri alınırsa süre, uyarı ve silme günlüğü tabloları kaldırılır. Kalıcı silinmiş ilan veya dosyaları geri getirmez; geri dönüş için dağıtım öncesi veritabanı/dosya yedekleri gerekir.
