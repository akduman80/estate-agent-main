# Sahibinden İlan Aktarımı

3 Aralık 2026. Yönetim adresi: `/admin/sahibinden-import`.

## İzinli kaynaklar ve gereken kullanıcı işlemi

Sahibinden’in resmî yardım belgeleri iki yöntemi doğruluyor:

- [Kurumsal mağaza veri transferi](https://yardim.sahibinden.com/hc/tr/articles/19749005158172-Kurumsal-Emlak-ve-Vas%C4%B1ta-Ma%C4%9Fazalar%C4%B1na-Sunulan-Veri-Transferi-Y%C3%B6ntemleri): Ofisim/Galerim ekranından yayındaki ilan dosyasını indirme; mağaza kullanıcısına indirme yetkisi verme; güncelleme dosyaları oluşturma.
- [API ile veri transferi](https://yardim.sahibinden.com/hc/tr/articles/19780244786460-API-Kullan%C4%B1m%C4%B1-ile-Veri-Transferi): hedef platformun EİDS entegrasyonu, Sahibinden değerlendirmesi ve API sözleşmesi gerekir. Mağazada hedef firma için erişim anahtarı oluşturulur. [Başvuru formu](https://www.sahibinden.com/veri-transferi-formu).

Bu modül bir dosya/manuel içe aktarıcıdır. API sözleşmesi, teknik dokümanı ve hedef platform onayı görülmeden API bağlantısı kurulmaz. Sayfa tarama, çerez kopyalama, CAPTCHA çözme, proxy veya erişim kısıtlaması aşma içermez. Üçüncü taraf bir XML beslemesi Sahibinden’in resmî API’si olarak kabul edilmez.

Kullanıcı Ofisim → İlan Aktarımı üzerinden resmî dosyayı indirmeli; iki danışmanın hesap adları/ID’leri ile eşleştirmeyi sağlamalıdır. 24 beklenen / 23 görünen farkını çözmek için yalnız aktif ilan dosyası yeterli olmayabilir: her danışmanın yayında, pasif, süresi bitmiş, onay bekleyen ve reddedilmiş ilan numaraları aynı zaman kesitinde karşılaştırılmalıdır. Bu durumların hiçbiri mevcut farkın doğrulanmış sebebi değildir.

## Dosya şeması

JSON, UTF-8 virgülle ayrılan CSV, güvenli XML ve Sahibinden resmî ZIP arşivi desteklenir. Resmî `ilanBilgileri_TARIH.json` içindeki `İlan Listesi` şeması gerçek 23 ilan / 332 fotoğraflık arşivle doğrulandı. XLSX ve HTML dosyaları desteklenmez. Başka bir resmî şema sürümü gelirse ayrıca doğrulanmalıdır.

Örnek: [sahibinden-import-example.json](sahibinden-import-example.json). Örnek ilan gerçek mağaza verisi değildir.

- JSON: `{"listings":[{...}]}` veya doğrudan ilan dizisi. Tekli manuel girişte de bir elemanlı dizi kullanılır.
- CSV: JSON örneğindeki alanlar sütun başlığı olur. `photos` ve `features` hücreleri geçerli JSON olmalıdır. İçteki çift tırnaklar CSV kuralına göre iki kez yazılır. Fiyat `1250000.50` biçimindedir; binlik ayırıcı kullanılmaz.
- XML: `<listings><listing>...</listing></listings>`. Her düz alan aynı isimli etikettir. Fotoğraflar `<photos><photo>ev-1.jpg</photo></photos>`; `features` etiketi içinde XML kaçışları uygulanmış JSON nesnesi bulunur. DTD ve ENTITY reddedilir; dış kaynak çözümlemesi kapalıdır.
- JSON/CSV/XML en fazla 5 MB / 100 kaynak ilan. Resmî ZIP en fazla 200 MB, 2000 dosya ve açılmış toplam 500 MB olabilir. ZIP yolları diske çıkarılmaz; traversal ve tekrarlanan girişler reddedilir. Eksik veya hatalı alan tüm önizlemeyi durdurur; sessizce satır atlanmaz.
- Resmî arşivin 32 karakterlik `İlan no` değeri **dosyanın kaynak kodudur**, gerçek sayısal ilan numarası olduğu iddia edilmez. Sayısal ilan numaraları ve danışman bilgisi bu arşivde yoktur. Kaynak kodları benzersiz bağlantı için korunur; eksik bilgiler uydurulmaz. Kaynakta olmayan 5 video dosyası eksik olarak raporlanır.
- `external_id`, `title`, `description`, `price`, `currency`, `type`, `category`, `city_id`, `district_id`, `advisor`, `photos` zorunludur. `photos: []` yalnız fotoğrafsız kaynak için kullanılmalıdır. İl/ilçe alanlarında mevcut uygulamanın metinsel konum değerleri kullanılmalıdır. Kategori/işlem mevcut ilan seçenekleriyle eşleştirilir.
- Mahalle, harita adresi, brüt/net m², alt kategori, oda, ısıtma, bina yaşı, eşya, kat, toplam kat, kullanım, site, imar, tapu, ada/parsel/pafta, emsal, gabari, kredi, takas, sahip uyruk, depozito, aidat, koordinatlar, cepheler ve mevcut `form_details` özellikleri desteklenir. Mevcut formun temizleme/doğrulama kuralları uygulanır.
- `features` ek özellikleri, mevcut `extra_fields` içindeki `ad`/`deger` yapısına dönüştürülür. Eşlenmeyen özgün bilgiler şifreli aktarım kaydında ve özel işlem yedeğinde korunur; otomatik olarak herkese açık alana taşınmaz.
- Kaynaktaki `user_id`, yetki, EİDS doğrulama/muafiyet, aktiflik ve onay alanları uygulanmaz. EİDS taşınmaz kimliği ve yetki bilgileri aktarım tarafından doğrulanmış kabul edilmez; mevcut ilan yönetim sürecinde tamamlanır.

## Fotoğraflar

Resmî ZIP içindeki tüm fotoğraflar MIME/boyut/piksel sınırlarıyla kontrol edilir; önizlemede yalnız özel yerel hazırlık alanına alınır. Seçilen taslakların aktarımı sırasında mevcut public/R2 diskine yazılır. Hazırlık içeriği SHA-256 ile yeniden doğrulanır; transaction başarısızsa yalnız o işlemde oluşturulan sahipsiz medya temizlenir. Manifestle manuel aktarımda fotoğraflar ayrıca yüklenebilir. URL’ler otomatik indirilmez.

Mevcut `public` medya diski ve R2 sürücüsü kullanılır; R2 ayarı, anahtarı ve bucket değiştirilmez. Dosyalar `listings/images/{işlemi_yapan_supervisor_id}/` altında mevcut medya servisine verilir. İlan sahipliği ayrıca emlakçı/danışman ilişkisiyle belirlenir; medya klasörü ilan sahibini değiştirmez.

İlan başına mevcut 35 fotoğraf / dosya başına 15 MB sınırı korunur. Fazlası sessizce kesilmez. Manifestteki her fotoğrafın yüklenmiş olması gerekir. Eksikte kayıt açılmaz. Aynı adlı farklı dosyalar yeniden adlandırılmalıdır. Ortak ilan fotoğrafları özgün dosyalar varsa SHA-256 ve sıra ile karşılaştırılır; yoksa içerik eşitliği **doğrulanamadı** olarak raporlanır. Taslak güncellemelerinde fotoğraflar eklenir; mevcut fotoğraf silinmez.

## Kullanım ve yetki

1. Aktif, e-postası doğrulanmış supervisor hesabıyla açın. Mevcut panel giriş/OTP katmanları korunur; yeni giriş yolu eklenmez.
2. İzinli dosya veya manuel JSON girin; her kaynak danışmanı mevcut emlakçı hesabı ve danışmanla eşleştirin. Danışmanın aktif emlakçı bağlantısı sunucuda doğrulanır. Mevcut hesaplar değiştirilmez/oluşturulmaz.
3. Fotoğrafları yükleyip önizleyin. Hiçbir işlem varsayılan seçili değildir. Ayrıntılardan kaynak alanları, eksik fotoğrafları ve farkları kontrol edin.
4. Yeni kayıtları tek tek veya topluca **taslak oluştur** olarak seçin. Normal Eloquent gözlemcileri ve mevcut form doğrulamaları çalışır. İlan aktif olmaz; EİDS, mevcut kota ve onay koşulları yayınlama akışında uygulanır. Aktarım yayınlama çağrısı yapmaz.
5. Aynı kaynak numarası kalıcı ve benzersiz bağlantıyla tanınır. Başlık/ada-parsel/adres-alan eşleşmeleri olası mükerrer olarak aktarımı engeller. Benzer başlıkları farklı gerçek taşınmazlardan ayırmak için insan incelemesi gerekir; benzerlik kesin eşleşme sayılmaz.
6. Doğruladığınız aday mevcut ilanı seçerek yalnız kaynak numarası bağlantısını kaydedebilirsiniz. Sahip/danışman uyuşmazsa işlem reddedilir. Bu bağlantı mevcut ilan satırını veya fotoğraflarını değiştirmez. Yeniden önizlemede ortak ilan farkları görünür.
7. Fiyat/açıklama/ek fotoğraf güncellemesi yalnız hiç yayınlanmamış, EİDS ile doğrulanmamış, pasif taslaklarda ve tek tek seçilen alanlarda yapılabilir. Yayındaki ilanlar yalnız raporlanır; mevcut yayınlanmış veriyi otomatik değiştirmez.
8. Sonuç raporunu JSON indirin. Kaynak satır/benzersiz numara, yeni/ortak/mükerrer/inceleme sayıları, danışman dağılımı, farklar ve satır bazlı sonuç/neden bulunur. Önizleme bir saat geçerlidir; sunucuda saklanan içerik kullanılır. Yeniden deneme ve eşzamanlı işlem kaynak numarası kontrolüne tabidir.

## Veritabanı ve yedek

Tek yeni tablo: `sahibinden_import_links`. Mevcut tablo, kullanıcı, EİDS, OTP ve R2 şemaları değiştirilmez. Kaynak numarası ve ilan bağlantısında unique kısıtları vardır. Kaynak içerik Laravel şifreli array cast ile saklanır; normal model çıktısında gizlidir. İlanın normal düzenlenmesi kaynak bağlantısını silmez. Mevcut ilan silme akışı engellenmez; silinmiş kaynağın izi tutulur ve otomatik tekrar aktarımı engellenir.

Her yazma öncesinde özgün kaynak ve varsa mevcut ilan/fotoğraf dökümü özel `local` diskte `sahibinden-imports/` altına alınır; yedek başarısızsa işlem durur. Satır bazlı transaction, diğer ilanların başarılı aktarımını korur. Hata günlükleri ve özel yedekler yalnız yetkili sunucu erişimine açık tutulmalıdır. Yüklenmiş dosyalar başarısız işlemde otomatik silinmez; mevcut medyanın yanlışlıkla silinmesi önlenir.

Üretime yazmadan envanter/döküm hazırlamak için yeni salt okunur komut:

```text
php artisan sahibinden:review --actor=SUPERVISOR_ID
php artisan sahibinden:review /guvenli/yol/ilanlar.json --actor=SUPERVISOR_ID --mapping=/guvenli/yol/danismanlar.json
```

Eşleştirme örneği: `{"Kaynak danışman adı":{"owner_id":1,"advisor_id":2}}`.
Komut veritabanına yazmaz; özel `local` diske envanter ve karşılaştırma raporu yazar. Aktarım tablosu henüz oluşturulmamışken de okunur önizleme yapılabilir. Bu ilan dökümü **tam veritabanı yedeğinin yerine geçmez**.

## Yayın kapısı

Bu çalışma canlıya yayımlanmamıştır. SSH hesabı mevcut deployment betiğindeki `ziyadeemlak` olarak doğrulandı. Üretim tabanı `af3237cf802c87f790d34649878627accb1615b5`, `main`, gerçek origin `akduman80/estate-agent-main` deposudur. Ayrı temiz üretim kopyasıyla test/derleme yapılır; yerel ana working tree üretimden farklıdır.

3 Aralık incelemesinde 47 tablolu tam MySQL dump, kod ve bekleyen diff özel sunucu yedeğine alındı; gzip roundtrip doğrulandı. Canlıda 11 ilan, 91 fotoğraf kaydı, 10 approved / 1 unpublished ilan ve sıfır danışman bağlantısı bulundu. Kullanıcı yeni taslaklar için mevcut #1 Süpervizör Admin hesabını seçti. Bu seçim canlıya yazma veya yayın onayı değildir. Yeni migration henüz üretime uygulanmadı.

Canlı envanterle karşılaştırılmış 15 yeni taslak / 245 fotoğraflık plan yerelde başarılıdır; mevcut 11 ilan aynı kalmıştır. Yedi ortak aday ve aynı mahalle/60 m² bilgisine sahip iki kaynak ilandan sonuncusu incelemede tutulur. Başlık/ada-parsel benzerliği kesin aynı taşınmaz kanıtı sayılmaz. Yayın ve canlı veri yazımı için bu somut plan ayrıca onaylanmalıdır. Onay sonrası üretim tabanı ve yedeğin güncelliği tekrar kontrol edilmelidir.

Belgelenmiş genel `scripts/deploy.sh`, **tüm bekleyen migration’ları çalıştırır**. Yereldeki ilgisiz migration’lar ve dosyalar bu işe dahil edilmez. Mevcut SSH/VPS + izole üretim tabanı + bundle/fast-forward yöntemi üretim checkout’ı doğrulandıktan sonra kullanılmalıdır. Bu modül için tek ek migration ayrıca açık yayın onayı kapsamında gözden geçirilmelidir. İlgisiz bekleyen migration varsa yayın durdurulmalıdır.

Yeni Filament sayfası için rota önbelleği kontrolü gerekir. Mevcut önbellek ve kaynaktan üretilen rota listesi arasında EİDS/OTP/eski mobil rotalar dahil karşılaştırma yapılmadan global önbellek temizlenmemelidir. Derleme, migration çıktısı, HTTP/UI ve önbellek kıran canlı URL doğrulaması tamamlanmadan yayın başarılı sayılmaz.

## Testler

`tests/Feature/SahibindenImportTest.php`: izin kontrolü, kaynak dosyaları, XML XXE engeli, zorunlu fotoğraflar, yabancı medya yolu reddi/transaction geri alma, danışman ilişkisi, mükerrer ve tekrar deneme, eski ilan eşleştirmesinde mevcut satırın korunması, şifreli kaynak içerik, normal ilan düzenlemesinden sonra bağlantı, SHA-256 fotoğraf karşılaştırması, ekleme sırasında silmeme, yayınlanmış ilan koruması, güncelleme alanı seçimi/eski önizleme reddi, gerçek admin rotası, Livewire önizleme/aktarım ve salt okunur envanter komutu.

Yerel testlerde yalnız bellek içi SQLite ve sahte depolama kullanılır. Mevcut EİDS ve OTP testleri dış servis çağrıları taklit edilerek çalıştırılır; gerçek EİDS/SSO/SMS teslimatı veya gerçek R2 yazması doğrulanmış sayılmaz.
