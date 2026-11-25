# HARFZADE — marka, Three.js ve ses araştırması

Araştırma tarihi: 25 Kasım 2026. Bu dosya doğrulanan bulgularla doğrulanamayan alanları ayırır; marka tescili veya hukuki uygunluk belgesi değildir.

## HARFZADE marka araştırması

`"HARFZADE"`, `"HARFZADE" marka oyun` ve `"HARFZADE" -site:zydemlak.com` sorguları kamuya açık web aramasında eşleşen indeksli sonuç döndürmedi. Bu sonuç tescil bulunmadığını veya benzer markalarla çakışma olmadığını kanıtlamaz.

[TÜRKPATENT Marka Araştırma](https://www.turkpatent.gov.tr/research) resmi sayfası erişilebilir; marka adı, eşleşme türü ve Nice sınıflarıyla sorgulama formu var. Bu araştırmada resmi sicilde HARFZADE adına tamamlanmış bir sorgu sonucu elde edilmedi. Dolayısıyla Türkiye tescil/başvuru durumu doğrulanamadı.

[WIPO Global Brand Database](https://branddb.wipo.int/) girişinde CAPTCHA doğrulaması döndü. CAPTCHA çözülmedi veya aşılmadı; uluslararası sicil sonucu alınamadı. [TÜRKPATENT marka açıklaması](https://www.turkpatent.gov.tr/marka) adların ve görsel işaretlerin marka olabileceğini açıklıyor; özgün oyun görseli oluşturulması kendiliğinden adın tescil bakımından serbest olduğu anlamına gelmez.

Teslim raporunda kullanılabilecek doğru sonuç: **HARFZADE adı için kamuya açık web ön araştırması yapıldı; kesin marka uygunluğu ve tescil boşluğu doğrulanamadı.** Mevcut kullanıcı talebiyle ad korunabilir; tescilli veya yasal olarak onaylı marka olduğu ileri sürülmemelidir. Hesap açılmadı, başvuru yapılmadı, ücret ödenmedi.

## Three.js sürümü ve lisansı

[Resmi GitHub latest release API](https://api.github.com/repos/mrdoob/three.js/releases/latest) kararlı sürümü `r187` olarak bildiriyor; yayın tarihi 30 Ekim 2026. [Resmi r187 package.json](https://github.com/mrdoob/three.js/blob/r187/package.json) sürümü `0.187.0`, paket lisansını MIT ve modül girişini `build/three.module.js` olarak belirtiyor. [Resmi npm metaverisi](https://registry.npmjs.org/three/latest) aynı sürüm ve lisansla ayrıca doğrulandı; metaveri bu klasörde `three-latest-metadata.json` olarak kaydedildi.

Paket kaynağı: `https://registry.npmjs.org/three/-/three-0.187.0.tgz`.

Paket bütünlük değeri: `sha512-Qiu7R+Cmh8CstZsY1uJOSWnVlfo7ZtNLV7mF8Jltk3LB3AtDu9cRZlcnRKkAk8Y4z6KKw35z7Y7Urd7jWY8etA==`.

[Resmi MIT lisansı](https://github.com/mrdoob/three.js/blob/r187/LICENSE) ticari kullanım, değiştirme ve yeniden dağıtıma izin verir; telif ve izin bildiriminin kopyalarda korunmasını şart koşar. Sunucuda barındırılacak modüllerle birlikte bu lisans dosyası da tutulmalıdır. Buna yazılımın garanti vermediğini belirten bölüm de dahildir.

Uygulama önerisi: sürümü `0.187.0` olarak sabitleyin; paketten yalnız kullanılan build dosyalarını ve MIT lisansını oyun klasörüne alın. Tüm npm paketini ziyaretçiye göndermeyin. Oyun modülünü ana sayfada yüklemeyin. Paket modüllerinin birbirlerine yaptığı yerel importları birlikte koruyun. Ham GitHub `r187/build/three.module.min.js` yolu bu araştırmada 404 döndürdü; çalıştığı varsayılmamalı. npm paketinin gerçek içeriği esas alınmalı.

[Resmi WebGLRenderer belgesi](https://threejs.org/docs/pages/WebGLRenderer.html) WebGL 2 gerektirdiğini; WebGL 1 desteğinin r163'ten beri bulunmadığını belirtiyor. Eski televizyon veya düşük donanımlı tarayıcılarda WebGL 2 yoksa oyun için WebGL gerektirmeyen hafif görünüm korunmalı. Bu bir uyumluluk çıkarımıdır; fiziksel televizyon testi yapılmadı.

## Konuşma ve ağız hareketinin teknik sınırı

[Web Speech API birincil spesifikasyonu](https://webaudio.github.io/web-speech-api/#speechsynthesisutterance-events) `boundary` olayını sözcük veya cümle sınırına erişim olarak tanımlar. Motor olay sağlıyorsa tarayıcı aktarır. [Olay alanları](https://webaudio.github.io/web-speech-api/#speechsynthesisevent-attributes) `charIndex`, `charLength` ve `elapsedTime` içerir; motor desteği yoksa bazı değerler sıfır olabilir. Karakter konumu konuşma konumuna yaklaşık bir eşlemedir. API fonem/visem zamanları veya sentezlenmiş sesin PCM dalga verisini sağlamaz.

Buna göre sunucunun konuşma başlama/bitişini izleyen ritmik ağız animasyonu, desteklenirse sözcük sınırlarına tepki ve metindeki hece/harflerden yaklaşık ağız pozu üretimi uygulanabilir. **Bu, ses dalgasından çıkarılmış gerçek fonem düzeyinde dudak senkronizasyonu olarak raporlanamaz.** Boundary vermeyen tarayıcıda başlangıç/bitiş olayına bağlı hafif ritmik alternatif kullanılmalı; ses durunca animasyon da durmalıdır.

Ses kalitesi cihazda/tarayıcıda bulunan Türkçe seslere bağlıdır. [Spesifikasyondaki voice kuralları](https://webaudio.github.io/web-speech-api/#speechsynthesisutterance-attributes) `getVoices()` listesinden seçimi ve sesin yerel/uzak olabilmesini açıklar. Belirli bir cihazda doğal Türkçe sesin varlığı test edilmeden tüm cihazlara garanti verilmemelidir.

Bu araştırmada üretim kodu, site ayarı, EİDS, veritabanı veya erişim yetkisi değiştirilmedi.
