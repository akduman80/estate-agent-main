# Kompakt reklam vitrini — onay bekleyen yerel sürüm

20 Kasım 2026. Bu düzeltme canlıya yayınlanmadı. Kullanıcının açık talimatı gereği masaüstü/mobil önizleme onayından sonra yayınlanabilir.

Çalışma kopyası: `output/gift-compact-work`, dal: `fix/compact-gift-showcase`. Üretimde salt okunur doğrulanan başlangıç commit’i: `ba05ed8ec24298ecab2130c64830c93e7cf5faf4`. Yerel ana çalışma alanındaki diğer bekleyen değişiklikler ve önceki yayın kopyası korunmuştur. Değişen eski reklam dosyaları ve canlı HTML, `output/gift-compact-backup-20261120` altında yedeklendi.

## Düzeltilenler

- Reklam vitrini masaüstünde 320 px (çok geniş ekranda 330 px), tablette 290 px ve telefonda 220 px. Kontroller bu yüksekliğin içindedir. Önceki masaüstü 410 px / mobil 520 px asgari yükseklik kaldırıldı.
- Bölüm başlığı küçültüldü; ürün fiyatları, logo, menü ve diğer mağaza bölümleri değiştirilmedi.
- Takvim varsayılan olarak kapalı, tek satırlık native `details/summary` bileşenidir. Açılınca yıl seçimi ve aylar görünür.
- Yaklaşan hediye günleri tarih sırasıyla önceliklidir. Ürün varyasyonları özel günler arasında dönüşümlü gösterilir; tek günün bütün ürünlerini arka arkaya göstererek diğer günleri bekletmez.
- Varsayılan geçiş 5 saniyedir. Önceki yönetici geçiş süresi ayarı ve durdurma seçeneği korunur. Görünmeyen sekme/reklamda gereksiz geçiş çalışmaz; klavye odağı slayttayken rotasyon bekler.
- Farkındalık günü ile millî anma/yas ayrıldı. Örneğin 20 Kasım’ın farkındalık mesajı, 22 Kasım Diş Hekimleri ve 24 Kasım Öğretmenler Günü reklamlarını engellemez. Gerçek anma/yas günlerinde satışsız görünüm ve ticari önizleme koruması devam eder.
- Etkin özel gün yoksa doğum günü/yıl dönümü reklamları; bunlar da yoksa genel hediye reklamı gösterilir. Etkin reklam alanı boş bırakılmaz. Yönetici bölümü bütünüyle kapatırsa bu ayara uyulur.
- İlk sunucu HTML’inde de görsel vardır; JavaScript beklenirken yalnız başlık görünen boş bir reklam alanı oluşmaz.
- Ürün fotoğraflarında `object-fit: contain` kullanılır. Başlıklar gerçek HTML olarak kalır; Türkçe metinler raster görsele gömülmez. Uzun başlıklar dar ekranlarda taşmadan gösterilir.
- Yüklenmiş gerçek görsel/video, dar alanda kırpılmadan gösterilir. Sessiz MP4, döngü, durdurma/devam ve medya yüklenemezse tematik görsele dönüş korunur.

## Görseller

Yerleşik **Imagegen** ile sekiz özgün sahne üretildi: kutlama, sevgi, aile, öğretmen/meslek, millî gün, dinî gün, anma ve diş hekimliği. CLI/API fallback kullanılmadı. Bunlardan mevcut 55 özel gün/reklam tanımı için ayrı tarih/motif kompozisyonları hazırlandı. Toplam 63 optimize WebP ve kaynak/prompt kayıtları yereldir.

Dağıtılacak dosyalar: `public/images/gift-occasions/showcase/`. Kaynak ve görsel eşleştirmeleri `sources.json`, gerçek prompt seti `prompts.json` içindedir. Ham özgün PNG’ler çalışma alanında `output/gift-compact-art-source/` altında saklanır. Ürünlerde mağazanın mevcut fotoğrafları kullanılmıştır; yeni ürün, fiyat, kampanya veya stok iddiası eklenmemiştir. Yeni üçüncü taraf stok fotoğrafı ya da uzak görsel bağımlılığı yoktur.

Tekrar üretim için `scripts/generate-gift-showcase.mjs` mevcut canvas modülü dizini, kaynak PNG dizini ve özel gün tanımlarının JSON dosyasını alır. Bu araç yalnız yerel varlık hazırlığı içindir; sunucuya yeni bir paket kurulması gerekmez.

## Doğrulama ve önizleme

`output/gift-compact-qa/results.json`: 320, 390, 600, 768, 1024, 1280 ve 1920 px ekran kontrolleri; 5 saniyelik geçiş, öncelik, durdurma, takvim aç/kapat, tarih önizlemesi, genel hediye yedeği, anma koruması, Türkiye saat dilimi ve gece yarısı yenilemesi.

320, 390 ve 1280 px genişlikte takvimdeki 53 tarihli özel günün tüm başlıkları ve görselleri tek tek kontrol edilir. İki yıl boyu reklam, boş dönem kontrolünde doğrulanır. Kalan mağaza HTML’inin canlı başlangıç sürümüyle byte düzeyinde aynı olduğu kontrol edilir.

`output/gift-compact-qa/phpunit-output.txt`: 13 PHPUnit/Livewire testi / 527 doğrulama başarılı. Bu testler mevcut yönetici, yerel medya ve resmî dinî takvim davranışlarını da kapsar. Üretim derlemesi, Blade derlemesi, JavaScript ve PHP sözdizimi kontrolleri çalıştırıldı.

`output/gift-compact-qa/media-results.json`: masaüstü ve mobilde gerçek örnek MP4 oynatma/durdurma/devam ve yüklenmiş görselin kırpılmadan gösterilmesi kontrol edildi. Test videosu daha önce bu proje için üretilmiş özgün animasyondur.

Bağımsız HTML önizlemesi: `output/gift-compact-preview/index.html`. İnternet gerektirmeyen yerel kopyadır; canlı sayfa değildir. Uygulama içi önizleme tarayıcı host’u erişilemediği için bu dosya ve ekran görüntüleri teslim edilir. Fiziksel cihaz yerine Chromium ekran boyutları kullanılmıştır.

## Kapsam ve yayın kapısı

EİDS, R2/medya diskleri, kimlik doğrulama, rotalar, veritabanı/migration, yönetici ayarları, Diyanet güncelleme komutu ve sunucudaki zamanlayıcı değiştirilmedi. Yalnız reklam görünümü, bu modülün slayt seçimi, görselleri ve ilgili testleri düzenlendi.

Tam dosya listesi: `docs/gift-compact-files.txt`. Canlıya yükleme, push veya sunucuda yazma işlemi yapılmadı. Önizleme onayından sonra üretim dalı/HEAD/durum/origin yeniden kontrol edilmeli; mevcut SSH/VPS yedekli yayın yöntemi kullanılmalı ve yalnız bu listedeki dosyalar yayımlanmalıdır.
