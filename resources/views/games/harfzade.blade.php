<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="theme-color" content="#080e20">
  <meta name="description" content="HARFZADE: Dinle, düşün, söyle, kazan! Türkçe sunuculu, sesli tahminli, üç boyutlu kelime yarışması. Tek kişi, aile veya takımlar; 4, 5, 6 ve 7 harfli final.">
  <title>HARFZADE — Dinle, düşün, söyle, kazan!</title>
  <link rel="icon" type="image/svg+xml" href="/games/harfzade/logo.svg">
  <link rel="preload" as="image" href="/games/harfzade/host.webp">
  <link rel="stylesheet" href="/games/harfzade/studio.css?v=2">
  <script type="module" src="/games/harfzade/game.js?v=2"></script>
</head>
<body>
<main class="app">
  <header class="topbar">
    <a class="brand" href="/harfzade" aria-label="HARFZADE başlangıç"><img src="/games/harfzade/logo.svg" width="42" height="42" alt=""><span>HARF<span>ZADE</span><small>Dinle, düşün, söyle, kazan!</small></span></a>
    <nav aria-label="Oyun araçları"><button id="pause" class="icon-button" hidden>Duraklat</button><button id="fullscreen" class="icon-button" title="Tam ekran görünümü">Tam ekran</button><button id="sound" class="icon-button" aria-pressed="true">Ses açık</button><button id="audio-open" class="icon-button">Ses ayarı</button><button id="rules-open" class="icon-button">Kurallar</button><a class="site-link" href="/">ZYDEMLAK’a dön</a></nav>
  </header>
  <section id="setup" class="setup">
    <div class="intro">
      <span class="eyebrow"><i></i> HARFLERİN BÜYÜK SAHNESİ</span>
      <h1>Bir harfle başlar.<br><em>Seninle tamamlanır.</em></h1>
      <p class="tagline">Dinle, düşün, söyle, kazan!</p>
      <div id="studio-setup" class="studio-frame" aria-label="HARFZADE yarışma stüdyosu"><div class="studio-loading">Stüdyo hazırlanıyor…</div></div>
      <div class="studio-caption"><span>Özgün stüdyo · Türkçe sunucu</span><span id="quality-badge">Grafikler hazırlanıyor</span></div>
      <div class="intro-features"><span><b>4—7</b> harf</span><span><b>1—3</b> yarışmacı / takım</span><span><b>∞</b> kelime heyecanı</span></div>
    </div>
    <form id="settings" class="settings card">
      <div class="card-heading"><span class="eyebrow">SAHNE SENİN</span><h2>Yarışmanı kur.</h2><p>Sesini aç. İlk harf sunucudan.</p></div>
      <fieldset><legend>Yarışmacı sayısı</legend><div class="mode-picker"><label><input type="radio" name="teams" value="1" checked><span>Tek kişi</span></label><label><input type="radio" name="teams" value="2"><span>2 takım</span></label><label><input type="radio" name="teams" value="3"><span>3 takım</span></label></div></fieldset>
      <div id="team-names" class="team-names"><label>Yarışmacı adı<input name="team1" maxlength="24" placeholder="Kelime ustası" autocomplete="off"></label><label hidden>2. takım adı<input name="team2" maxlength="24" placeholder="Mavi takım" autocomplete="off"></label><label hidden>3. takım adı<input name="team3" maxlength="24" placeholder="Altın takım" autocomplete="off"></label></div>
      <div class="select-row"><label>Yarışma<select id="competition"><option value="classic">Klasik yarışma</option><option value="family">Aile yarışması</option><option value="quick">Hızlı oyun</option><option value="practice">Antrenman</option><option value="final">Final mücadelesi</option></select></label><label>Zorluk<select id="difficulty"><option value="easy">Kolay</option><option value="normal" selected>Orta</option><option value="hard">Zor</option></select></label></div>
      <div class="select-row"><label>Tahmin başına süre<select id="duration"><option value="20">20 saniye</option><option value="30" selected>30 saniye</option><option value="45">45 saniye</option><option value="60">60 saniye</option><option value="90">90 saniye</option></select></label><label>Yanıt yöntemi<select id="input-mode"><option value="voice">Mikrofon</option><option value="keyboard">Klavye</option></select></label></div>
      <label class="check-label"><input type="checkbox" id="remember">Rekorumu ve yarım kalan yarışmamı bu cihazda hatırla.</label>
      <p class="privacy" id="privacy">Mikrofon sesi tarayıcının tanıma hizmetinde işlenebilir. Site ses kaydı tutmaz. Cihazda kayıt yalnız yukarıdaki seçeneği açarsanız yapılır; sunucuya gönderilmez.</p>
      <button class="primary start" type="submit">Yarışmayı başlat <span aria-hidden="true">✦</span></button>
      <div id="resume-box" class="resume-box" hidden><button id="resume-saved" type="button" class="secondary">Yarım kalan yarışmaya dön</button><button id="clear-save" type="button" class="text-button">Yerel kaydı sil</button></div>
      <p id="personal-best" class="setup-note">4 · 5 · 6 harfli turlar ve 7 harfli Zirve Turu</p>
    </form>
  </section>
  <section id="game" class="game" hidden>
    <div class="game-top"><div><span id="round-label" class="eyebrow"></span><h1 id="turn-label"></h1></div><div class="round-progress" id="progress-label"></div><button id="restart" class="icon-button">Yeni yarışma</button></div>
    <div id="scores" class="scores" aria-label="Puan tablosu"></div>
    <div class="arena">
      <section class="board-panel card" aria-label="Kelime tahtası">
        <div class="board-top"><div><span id="word-info"></span><p id="rights-info"></p></div><div id="timer" class="timer" role="timer" aria-label="Kalan tahmin süresi"><strong>—</strong><small>sn</small></div></div>
        <div id="clues" class="clues" aria-label="Açılan harfler"></div>
        <div id="board" class="board" role="group" aria-label="Tahminler"></div>
        <div class="legend"><span><i class="correct">✓</i>Doğru yer</span><span><i class="present">↔</i>Başka yerde</span><span><i class="absent">×</i>Yok</span></div>
        <form id="guess-form" autocomplete="off"><label class="sr-only" for="guess">Kelime tahmininiz</label><div class="guess-row"><input id="guess" type="text" inputmode="text" autocapitalize="characters" spellcheck="false" placeholder="Tahminini yaz" aria-describedby="mic-status"><button id="submit" type="submit" class="secondary">Gönder</button></div></form>
        <div id="recognized" class="recognized" hidden><span id="recognized-text"></span><button id="correct-voice" type="button" class="text-button">Düzelt</button></div>
        <div class="play-controls"><button id="mic" class="primary"><span class="mic-waves" aria-hidden="true"><i></i><i></i><i></i><i></i></span><span id="mic-label">Mikrofonu aç</span></button><button id="keyboard" class="secondary">Klavye</button><button id="hint" class="secondary">İpucu <small>−100</small></button></div>
        <p id="mic-status" class="mic-status" role="status"></p>
        <div class="bonus-bar" aria-label="Özel hamleler"><button id="treasure" class="bonus-button">Harf Hazinesi <b>0</b></button><button id="gold-letter" class="bonus-button">Altın Harf <b>1</b></button><button id="risk" class="bonus-button" aria-pressed="false">Riskli Hamle <small>+%50 / −100</small></button></div>
        <div class="stats-strip"><span id="streak-label">Seri Zafer 0</span><span id="last-award">İlk harf sunucudan.</span><span id="target-label"></span></div>
      </section>
      <aside class="host-panel card">
        <div class="host-heading"><span class="eyebrow">HARFZADE SUNUCUSU</span><span id="host-state">Hazır</span></div>
        <div id="studio-play" class="studio-frame" aria-label="Hareketli sanal sunucu"></div>
        <div id="host-avatar" class="host-caption"><span class="on-air"><i></i> SENİNLE AYNI SAHNEDE</span><p id="message" role="status" aria-live="polite">HARFZADE’ye hoş geldin.</p></div>
        <div class="host-buttons"><button id="repeat" class="icon-button">Tekrar dinle</button><button id="continue" class="primary" hidden>Sıradaki kelime</button></div>
        <div class="host-foot"><span>✦</span> Bir harf. Bin ihtimal.</div>
      </aside>
    </div>
  </section>
  <section id="winner" class="winner card" hidden><span class="eyebrow">ZİRVE TURU TAMAMLANDI</span><div id="studio-winner" class="studio-frame" aria-label="Final kutlaması"></div><div class="trophy" aria-hidden="true">✦</div><h1 id="winner-title"></h1><p id="winner-copy"></p><div id="final-scores" class="final-scores"></div><div id="final-stats" class="final-stats"></div><button id="play-again" class="primary">Bir yarışma daha</button><a href="/">ZYDEMLAK’a dön</a></section>
  <div id="connection" class="connection" role="status" hidden>Bağlantı kesildi. Klavyeyle oynayabilirsin; ses tanıma bağlantı gerektirebilir.</div>
  <footer>HARFZADE <span>·</span> Özgün Türkçe kelime yarışması <span>·</span> <a href="/">ZYDEMLAK</a><span>·</span><button id="graphics-open" class="text-button">Grafik ayarı</button></footer>
</main>
<dialog id="audio-dialog"><div class="dialog-top"><h2>Ses masası</h2><button class="icon-button" data-close>Kapat</button></div><label>Sunucu sesi <output id="voice-value">90%</output><input id="voice-volume" type="range" min="0" max="100" value="90"></label><label>Özgün müzik <output id="music-value">12%</output><input id="music-volume" type="range" min="0" max="100" value="12"></label><label>Efektler <output id="effects-value">40%</output><input id="effects-volume" type="range" min="0" max="100" value="40"></label><label>Türkçe sunucu sesi<select id="voice-choice"><option value="">Cihazın Türkçe sesi</option></select></label><label class="check-label"><input id="countdown-sound" type="checkbox">Klavye modunda son saniyeleri seslendir</label><p>Mikrofon açıkken müzik ve efektler tamamen susar. Sunucu konuşurken müzik otomatik kısılır. Sesler ilk dokunuştan sonra etkinleşir.</p></dialog>
<dialog id="graphics-dialog"><div class="dialog-top"><h2>Stüdyo görünümü</h2><button class="icon-button" data-close>Kapat</button></div><label>Grafik kalitesi<select id="graphics"><option value="auto">Otomatik</option><option value="high">Yüksek · 3B stüdyo</option><option value="low">Hafif · düşük yük</option></select></label><p id="performance-info">Cihazın grafik desteği ölçülüyor.</p><p>Hareket azaltma tercihiniz korunur. Grafik desteği olmayan televizyonlarda ve düşük performanslı cihazlarda hafif görünüm kullanılır. Sunucu görseli özgün bir insan dokusudur; ağız hareketleri konuşma olaylarına dayalı yaklaşık animasyondur.</p></dialog>
<dialog id="rules"><div class="dialog-top"><h2>HARFZADE kuralları</h2><button id="rules-close" class="icon-button" data-close>Kapat</button></div>
  <p><strong>Yarışma:</strong> Her takım 4, 5 ve 6 harfli birer kelime oynar; 7 harfli Zirve Turu çift puanlı finaldir. Hızlı oyun 4, 5 ve 7 harflidir. Final mücadelesi yalnız 7 harflidir. Aile modu kolay kelimelerle başlar; antrenmanda süre sınırı yoktur ve rekor yarışmasına dahil edilmez. Her takım eşit sayıda, aynı zorlukta kelime oynar.</p>
  <p><strong>Tahta:</strong> Her kelimeye 6 tahmin. İlk harf ücretsiz. Yeşil ✓ doğru konum, altın ↔ başka konum, gri × kelimede yok. Doğru konumdaki harfler sonraki satırda ücretsiz korunur. Tekrarlı harfler gerçek sayısına göre değerlendirilir. Sözlükte olmayan veya aynı tahmin hak tüketmez.</p>
  <p><strong>Temel puan:</strong> Harf sayısı × 100 − ilkinden sonraki her tahmin için 50 − ücretli ipucu başına 100; en az 50. Finalde temel puan ikiye katlanır. Süre bitimi bir hakkı tüketir. Bulunamayan kelime 0 puandır.</p>
  <p><strong>Özgün bonuslar:</strong> Zaman Bonusu, başarılı son tahminde kalan sürenin oranına göre 0–50 puan. Seri Zafer, art arda bulunan her kelime için ikinci kelimeden itibaren 50, 100, 150 ve en fazla 200 ek puan. İlk üç tahminde bulunan kelime Harf Hazinesi'ne bir harf kazandırır (en fazla 3); bu harf ücretsiz ipucu olarak kullanılabilir. Altın Harf yarışma başına bir ücretsiz ipucudur. İpucu son harfi açmaz. Riskli Hamle yalnız ilk tahminden önce seçilir: doğru kelimede temel puanın %50'si eklenir, bulunamazsa 100 puan kesilir; toplam puan eksiye düşmez. Ödüller yalnız sanal puandır.</p>
  <p><strong>Sesli oyun:</strong> Sunucu bitince mikrofon açılır; süre gerçek dinleme başlangıcında işler. Final ses sonucu otomatik işlenir. Kısa düzeltme penceresinde Düzelt'e dokunarak yanlış algılanan kelimeyi değiştirebilirsiniz. İzin ve bağlantı hatalarında süre durur; kalan süre korunur. Tek dokunuşla mikrofon veya klavye kullanılabilir. Tarayıcı sunucu konuşurken ve mikrofon açıkken müzik/efektler sınırlandırılır.</p>
  <p><strong>Gizlilik ve uyumluluk:</strong> Mikrofon HTTPS, izin ve tarayıcı desteği gerektirir. Android'de Chrome, iPhone'da destekleyen Safari; destek yoksa klavye. Tarayıcının tanıma hizmeti sesi dış sunucuda işleyebilir; HARFZADE ses kaydı tutmaz. İsteğe bağlı kayıt açılırsa yalnız bu cihazda adlar, oyun durumu ve rekor saklanır; kapatarak/silerek kaldırabilirsiniz. Sekme değişiminde oyun duraklar. Eşit en yüksek puan ortak birinciliktir.</p>
</dialog>
<noscript>HARFZADE’yi oynamak için JavaScript’i etkinleştirin.</noscript>
</body>
</html>
