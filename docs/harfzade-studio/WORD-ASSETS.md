# HARFZADE Türkçe kelime varlıkları

`dictionary.js` tahmin kabulü için, `answers.js` ise ayrı cevap seçimi için hazırlanmıştır. İki liste bağımsız amaçlarla kullanılır; kabul edilen bir tahminin cevap seçimi havuzunda bulunması gerekmez.

`answerPools` dışa aktarımı: `{ easy: {4: [], 5: [], 6: [], 7: []}, normal: {...}, hard: {...} }`.

`acceptedWords` dışa aktarımı: `{4: [], 5: [], 6: [], 7: []}`.

Kaynak: [Zemberek ana Türkçe sözlüğü](https://github.com/ahmetaa/zemberek-nlp/blob/master/morphology/src/main/resources/tr/master-dictionary.dict), Ahmet A. Akın ve Mehmet D. Akın, Apache 2.0. Kaynak dosya SHA-256 özeti `word-asset-notes.json` içinde bulunur. Projedeki mevcut Zemberek copyright bildirimi ve Apache 2.0 lisansı dağıtımda korunmalıdır. Bu işlem ana sözlüğü filtreler, normalize eder ve elle gözden geçirilmiş yaygın türetim/çoğul biçimlerle tamamlar; değişiklik bildirimi iki JS dosyasının başında bulunur.

Normalizasyon: NFC, Türkçe büyük harf (`ı → I`, `i → İ`), oyunla tutarlılık için `Â → A`, `Î → İ`, `Û → U`. Yalnız 29 harfli Türkçe alfabe, yalnız 4–7 harf. Özel ad/abbreviation metadata içeren satırlar ve büyük harfle başlayan sözlük kaynakları alınmaz. Bazı sözlüklerde özel adlarla ortak sözcük anlamı bulunan `ORDU` gibi maddeler sözlükteki ortak anlamlarıyla kabul edilir; bu, özel isimlere ayrı bir oyun modu oluşturmaz. Açık marka örnekleri çıkarılmıştır.

Cevaplar mevcut 1.988 kelimelik seçkiden uygun maddeler korunarak, günlük kullanımlı 7 harfli sözcüklerle genişletildi. Uygunsuz/argo, yetişkin, uyuşturucu, belirgin grafik şiddet ve hakaret örnekleri için editoryal filtre hem tahmin hem cevap listelerine uygulanmıştır. Filtre bağlama bağlı tüm anlamları kusursuz sınıflandıran bir dil modeli değildir; bakım gerektirebilir.

Kolay/orta/zor ayrımı, elle seçilmiş günlük sözcüklere öncelik veren ve nadir harfler/ünsüz kümeleri üzerinden sıralayan açıklanmış bir editoryal yöntemdir. Zorluk etiketleri bilimsel korpus sıklığı veya kullanıcı çalışması sonucu değildir. Her seviye/uzunlukta en az 100 kelime vardır. Seviyeler kendi aralarında farklı cevap kümeleridir; aynı yarışmada tekrar engeli ayrıca oyun motorunda uygulanmalıdır.

Bu kabul listesi tam bir Türkçe biçimbilim motoru değildir. Daha az yaygın geçerli çekimler listede yoksa oyun bunları tanımayabilir. Yaygın `EVLER`, `İSİMLER`, `ATLI`, `ÇİÇEKÇİ`, `KONUŞMA` gibi biçimler bu nedenle elle doğrulanan ek listeden dahil edilmiştir. Yapay olarak bütün köklere rastgele ek getirilmemiştir.

Yeniden üretim: proje kökünden `node output/harfzade-studio-assets/build-word-assets.mjs`. Kaynak olarak `output/harfzade-qa/master-dictionary.dict` ve önceki `output/harfzade-work/public/games/harfzade/words.js` gerekir. Doğrulama: `node --test output/harfzade-studio-assets/word-assets.test.mjs`.

Sayılar ve çıkarılan eski cevaplar `word-asset-notes.json` içindedir. Geliştirme araçları ve notlar varlık klasöründedir; oyun yalnız iki veri modülünü yüklemelidir. Kabul listesi sonraki sürümde dinamik `import()` ile yalnız oyun açıldığında yüklenebilir.
