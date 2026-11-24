# HARFZADE

Bağımsız adres: https://www.zydemlak.com/harfzade

HARFZADE — Dinle, düşün, söyle, kazan!

Bu sürüm kullanıcı talebiyle sıfırdan hazırlanmıştır; eski ZIP paketi sağlanmamıştır. Logo, ekranlar ve kurallar bu oyun için oluşturulmuştur. Başka yarışmalara ait görsel, marka veya müzik içermez. Ücretli servis, hesap, yeni yetki, veritabanı tablosu, API veya yönetim paneli gerektirmez.

## Kurallar

1, 2 veya 3 yarışmacı/takım. Her takım sırasıyla 4, 5 ve 6 harfli birer kelime; sonra 6 harfli bir final kelimesi oynar. Takımların kelimeleri farklı, hak ve puan koşulları aynıdır. Kelimeler yarışma boyunca tekrar etmez. Her kelimeye 6 hak; ilk harf ücretsiz. Renkler harf tekrar sayısına duyarlıdır.

Puan = en az 50 olacak şekilde `harf sayısı × 100 − (kullanılan tahmin − 1) × 50 − ipucu × 100`. Finalde sonuç ikiyle çarpılır. Bulunamayan kelime 0 puan. İpucu son harfi açmaz. Süre bitimi bir hakkı kullanır. Geçersiz uzunluk veya aynı tahmin hakkı tüketmez. Her yeni hak 20, 30, 45, 60 veya 90 saniye. En yüksek puan eşitse ortak birincilik.

## Ses ve gizlilik

Web Speech API, `tr-TR` konuşma tanıma; cihazın Türkçe sesleri arasında varsa doğal/çevrimiçi ses tercihiyle Speech Synthesis. Ses kalitesi ve destek cihaz/tarayıcıya bağlıdır. Sunucu karşılar, kuralları ve sırayı açıklar, ilk harfi ve uzunluğu söyler, tahmin ister, tahminlere tepki verir ve sonuçları açıklar. Tarayıcı oynatmayı engellerse tekrar dinleme, mikrofonu tek dokunuşla açma ve klavye alternatifi vardır.

Sunucu konuşmadan önce tanıma iptal edilir ve kapanış olayı beklenir. Sunucu bitmeden mikrofon başlatılmaz; bitişte yankı için kısa tampon vardır. Zamanlayıcı sadece tanıma `onstart` sonrasında işler. Hata, yeniden bağlantı ve sunucu konuşmasında kalan süre saklanır. Sekme değişimi/kurallar oyunu duraklatır. Mikrofon açılmazsa otomatik bir tahmin hakkı harcanmaz. Final tanıma sonucu otomatik gönderilir. Belirsiz çok kelimeli sonuçlar otomatik değerlendirilmez.

HARFZADE MediaRecorder, depolama, çerez, analiz veya veri gönderme kodu içermez. Takım adları, tahminler ve puanlar yalnız bellektedir. Tarayıcının tanıma hizmeti sesi kendi sunucularında işleyebilir; kurulum ekranında bu açıklanır. Var olan sitenin genel HTTPS ve HTTP güvenlik politikaları korunur.

Teknik referanslar: [MDN konuşma tanıma başlangıcı](https://developer.mozilla.org/en-US/docs/Web/API/SpeechRecognition/start_event), [MDN hata türleri](https://developer.mozilla.org/en-US/docs/Web/API/SpeechRecognitionErrorEvent/error), [MDN Web Speech API](https://developer.mozilla.org/en-US/docs/Web/API/Web_Speech_API/Using_the_Web_Speech_API).

## Kelime havuzu

Elle seçilen sözcükler [Zemberek ana sözlüğü](https://github.com/ahmetaa/zemberek-nlp/blob/master/morphology/src/main/resources/tr/master-dictionary.dict) ile normalize edilerek karşılaştırıldı; eşleşmeyenler çıkarıldı. 454 dört harfli, 1.061 beş harfli ve 473 altı harfli: toplam 1.988 sözcük. Uzunluk, alfabe ve tekrar denetimleri testtedir. Bu sözlük karşılaştırması TDK sertifikasyonu anlamına gelmez.

Kaynak sözlük SHA-256: `95b6c82a6f7e61dba51f4afedb97ac8727ba966d0556b5837434a3e09ac82711`. Zemberek copyright/lisans bildirimi `public/games/harfzade/THIRD-PARTY-LICENSE.txt` dosyasındadır; Apache 2.0 lisansının tam metni `public/games/harfzade/APACHE-2.0.txt` dosyasındadır. Kaynağın tamamı kopyalanmadı; seçilmiş havuz bu kaynakla doğrulandı.

## Test ve yayın

`node --test tests/harfzade-core.test.mjs`; Laravel `HarfzadeTest`; üretim `npm run build`. Tarayıcı senaryoları izole Chromium oturumunda yapılır. Konuşma olaylarını taklit eden testler gerçek mikrofon/telefon testi olarak raporlanmaz.

Mevcut SSH/VPS altyapısıyla, güncel üretim commit'inden izole hazırlanan Git bundle kullanılır. Yayın kilidi, kaynak/derleme/yapılandırma yedeği, dosya izin listesi, bekleyen migration denetimi ve değişmeyen kaynakların SHA-256 kontrolü uygulanır. Migration çalıştırılmaz. Üretim build'i yapılır; ana sitenin önceden derlenmiş varlıkları korunur. Yalnız yeni rota için mevcut rota/görünüm önbelleği yenilenir. Diğer bekleyen değişikliklerin durum ve fark kayıtları birebir karşılaştırılır.

Gerçek Android Chrome ve iPhone Safari testinde: HTTPS adresini açın, Mikrofon seçip yarışmayı başlatın, izin verin. Sunucuyu dinleyin; mikrofon açılınca istenen uzunlukta kelime söyleyin. Kutuların otomatik dolmasını ve puanın değişmesini kontrol edin. Sunucu konuşurken kendi sesinin tahmine dönüşmediğini, izin reddinde sürenin durduğunu ve tek dokunuşla geri açılabildiğini deneyin. Bu test fiziksel cihazda kullanıcıyla tamamlanmalıdır.
