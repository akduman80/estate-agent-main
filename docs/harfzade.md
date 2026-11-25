# HARFZADE — stüdyo sürümü

Adres: https://www.zydemlak.com/harfzade · Slogan: **Dinle, düşün, söyle, kazan!**

## Bağımsız modül ve ana menü

Oyun Laravel'in mevcut `games.harfzade` görünüm rotasında çalışır. Yeni API, tablo, migration, kimlik doğrulama veya yönetim ayarı yoktur. Ana menüde ve mobil menüde Hediye Mağazası ile Dokümanlar arasındaki koyu lacivert bağlantı `components/harfzade-nav.blade.php` bileşenidir. Yeşil mevcut H logosu, iki renkli HARFZADE adı ve yeşil YENİ etiketi kullanılır. Küçük `public/css/harfzade-nav.css` yalnız menüyle ilgili stiller sağlar; büyük grafik/ses/kelime kodu ana sayfada yüklenmez. Orijinal ZYDEMLAK logosunun kaynağı korunur.

## Yarışma

Tek kişi veya 2/3 takım; klasik, aile, hızlı, antrenman ve final mücadelesi. Klasik/aile/antrenman 4,5,6,7; hızlı 4,5,7; final yalnız 7 harflidir. Son 7 harfli kelime Zirve Turu'dur. Her takım aynı mod, zorluk ve uzunluklarla eşit sayıda kelime oynar. Aile seçimi kolay düzeye ve iki takıma geçer; ayarlar değiştirilebilir. Antrenmanda süre sınırı yoktur ve kişisel rekora dahil edilmez.

Her kelime 6 tahmin. İlk harf ücretsiz; doğru konumdaki harfler sonraki satırda ücretsiz korunur. Yeşil ✓ doğru yer, altın ↔ başka yer, gri × yok. Tekrar sayısı gerçek kelimeye göre değerlendirilir. Geçersiz uzunluk, sözlükte bulunmayan ve daha önce denenmiş tahmin hak tüketmez. Süre bitimi bir hak tüketir; her yeni hak yeni süreyle başlar. Son harf ipucuyla açılmaz.

Temel puan: `max(50, harf×100 − (tahmin−1)×50 − ücretli ipucu×100)`. Finalde temel puan ×2. Bulunamayan kelime 0 puan. Başarılı tahminde kalan sürenin oranıyla 0–50 Zaman Bonusu; ikinci art arda kelimeden itibaren 50,100,150 ve en fazla 200 Seri Zafer bonusu. İlk üç hakta bulunan kelime Harf Hazinesi'ne bir harf ekler (en fazla 3); bu harf ücretsiz ipucudur. Altın Harf yarışma başına bir ücretsiz ipucu. İlk tahminden önce seçilebilen Riskli Hamle başarıda temel puanın %50'sini ekler; başarısızlıkta 100 keser, puan eksiye inmez. Eşit en yüksek puan ortak birincilik. Ödüller yalnız sanal puandır.

## Stüdyo, sunucu ve ses

`studio.js`: Three.js ile fiziksel geometri, katmanlı LED duvar, orijinal ışık/taşıyıcı düzeni, sahne zemini, takım kürsüleri, aktif takım ışığı, kamera geçişi, başarı ışığı ve final konfeti. Three.js **0.187.0**, resmi npm paketinden yerel tek modüle paketlenmiştir; `vendor/LICENSE` MIT bildirimidir. WebGL 2 bulunmazsa veya bağlam kaybolursa Canvas2D stüdyo devreye girer. Donanım ve ölçülen kare hızına göre DPR/ışık yoğunluğu düşürülür. Normal kare sınırı yüksek kalitede 45, düşükte 30; hareket azaltma tercihinde 15. Gizli sekme/görünmez kapsayıcı çizimi durdurur; kaynaklar sayfa kapanışında bırakılır.

Sunucu, yerleşik Imagegen ile oluşturulmuş özgün kurgusal insan görselidir. 768×1152 WebP ~63 KB; istemde gerçek kişi referansı yoktur. Prompt ve köken notları `docs/harfzade-studio/` içindedir. Gerçek üç boyutlu insan rig'i değildir: sahnede 2.5D doku, baş/kol/göz bölgesi deformasyonu ve konuşma olaylarına bağlı yaklaşık ağız hareketi kullanılır. **Fonem/visem düzeyinde gerçek dudak eşzamanlaması iddia edilmez.** Web Speech API bu veriyi sağlamaz. Sunucu sesi cihazdaki Türkçe seslerden seçilir; varsa doğal/çevrimiçi ses tercih edilir. Ses kalitesi cihaz desteğine bağlıdır.

`audio.js`: dış kayıt kullanmayan özgün prosedürel arpej ve başlangıç, harf, doğru/yanlış, süre, tur, final, alkış ve kazanan efektleri. Müzik/efekt/sunucu sesleri ayrı ayarlanır. Mikrofon açıkken müzik ve efekt yolları sıfırlanır; sunucu konuşurken müzik kısılır. Klavye modunda son saniye sesi isteğe bağlıdır. Tarayıcı oynatma kısıtları için ses sistemi ilk dokunuşta açılır.

## Mikrofon ve gizlilik

`SpeechRecognition`/`webkitSpeechRecognition`, `tr-TR`. İlk yarışma dokunuşunda izin hazırlığı yapılır; hazırlık süresi tahminden sayılmaz. Sunucu öncesinde tanıma iptal edilir ve kapanış olayı beklenir; kapanış doğrulanmazsa sunucu seslendirilmez. Sunucu bittikten ve yankı tamponundan sonra dinleme açılır. Sayaç yalnız tanımanın `onstart` olayında işler. Hata, konuşma, yeniden bağlantı ve duraklamada kalan süre korunur. Geçici ağ/sessizlik için en fazla iki kontrollü deneme; izin reddi için açıklama ve tek dokunuşlu yeniden açma. Klavye her zaman alternatif.

Final tanıma sonucu otomatik değerlendirilir. 950 ms düzeltme penceresinde Düzelt düğmesi otomatik gönderimi iptal eder ve algılanan metni değiştirmeye izin verir. Aynı sonuç iki kere işlenmez; sözlük/uzunluk ve tekrar kontrolü hak tüketmeden yapılır. Tek kelime veya harf harf söylenen kelime desteklenir; belirsiz çok kelimeli sonuçlar otomatik kabul edilmez.

HARFZADE ses kaydetmez, mikrofon akışı arşivlemez ve kendi sunucusuna ses/tahmin göndermez. Tarayıcının hizmeti sesi dış sunucusunda işleyebilir; bu kurulum ekranında belirtilir. Cihazda rekor/yarım kalmış oyun saklama **varsayılan kapalı**, açık kullanıcı seçimine bağlıdır. Açılırsa yalnız bu origin'in `localStorage` alanında adlar, puanlar ve oyun durumu saklanır; kapatmak/silmek kaldırır. Depolama engellense de oyun çalışır. Sekme değişimi ve ayarlar duraklatır; çıkış uyarısı vardır.

## Türkçe kelimeler ve lisans

`dictionary.js`: 15.346 kabul edilen tahmin (4:1923, 5:4785, 6:4576, 7:4062). `answers.js`: ayrı seçilmiş cevaplar; toplam 2.562, kolay/orta/zor ve 4–7 harf olarak ayrılır; her küme en az 108 cevap içerir. NFC/Türkçe büyük harf ve şapkalı ünlü normalizasyonu uygulanır. Zemberek Apache 2.0 kaynağından özel ad/kısaltma ve editoryal uygunsuz örnekler çıkarılır; elle gözden geçirilen yaygın biçimler eklenir. Copyright ve tam Apache lisansı oyun klasöründe korunur. Kaynak SHA-256 ve sayılar `docs/harfzade-studio/word-asset-notes.json` içinde.

Zorluk düzeyleri editoryal seçki/harf örüntüsüne dayanır; bilimsel sıklık ölçümü değildir. Sözlük tam Türkçe biçimbilim motoru değildir; bazı nadir geçerli çekimleri tanımayabilir. Bu durum hak tüketmez. Filtre bütün bağlam/anlamları kusursuz sınıflandırdığı iddiasını taşımaz.

## Test, yayın ve sınırlar

Node testleri: `node --test tests/harfzade-core.test.mjs tests/harfzade-services.test.mjs`. Laravel `HarfzadeTest` ve `HarfzadeNavigationTest`. İzole Chromium'da tüm modlar, 1/2/3 takım, 4–7 harf, puan/bonus/risk, ipuçları, tanıma olayları, düzeltme, izin/ağ/kapanış hatası, kayıt, duraklatma, responsive ekranlar, grafik ve gerçek klavye akışı doğrulanır. Tanıma olaylarını taklit eden testler gerçek akustik mikrofon testi değildir.

Mevcut SSH/VPS yayın yöntemi, güncel üretim commit'inden izole klon, yalnız ilgili dosyalar, izin listesi, yayın kilidi, özel kaynak/runtime yedeği, değişmeyen kaynak ve `.env` hash kontrolü, bekleyen fark/durum karşılaştırması kullanılır. Build çalıştırılır; ana sitenin mevcut derleme varlıkları korunur. Migration çalıştırılmaz. Mevcut rotaların yöntem/hedef/middleware'leri korunur. EİDS'e dokunulmaz.

Gerçek Android/iPhone, Mac ve televizyon donanımı ile gerçek mikrofon akustik testi fiziksel erişim gerektirir; yapılmadıysa sonuç raporunda açıkça belirtilir. HARFZADE adı için kamuya açık ön araştırma yapıldı, kesin marka tescil uygunluğu doğrulanamadı; ayrıntılı kaynaklar `docs/harfzade-studio/research.md` içindedir. Ücretli hizmet/abonelik veya yeni hesap/erişim yetkisi oluşturulmaz.
