<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="theme-color" content="#121522">
  <meta name="description" content="HARFZADE: Dinle, düşün, söyle, kazan! Türkçe sesli sunucuyla tek kişilik veya iki ve üç takımlı kelime yarışması.">
  <title>HARFZADE — Dinle, düşün, söyle, kazan!</title>
  <link rel="icon" type="image/svg+xml" href="/games/harfzade/logo.svg">
  <link rel="stylesheet" href="/games/harfzade/game.css?v=1">
  <script type="module" src="/games/harfzade/game.mjs?v=1"></script>
</head>
<body>
<main class="app">
  <header class="topbar">
    <a class="brand" href="/harfzade" aria-label="HARFZADE başlangıç"><img src="/games/harfzade/logo.svg" width="42" height="42" alt=""><span>HARF<span class="brand-accent">ZADE</span><small>Dinle, düşün, söyle, kazan!</small></span></a>
    <nav aria-label="Oyun araçları"><button id="sound" class="icon-button" aria-pressed="true" title="Sunucunun sesini aç veya kapat">Ses açık</button><button id="rules-open" class="icon-button">Kurallar</button><a class="site-link" href="/">ZYDEMLAK</a></nav>
  </header>
  <section id="setup" class="setup">
    <div class="intro"><span class="eyebrow">KELİMELERİN SAHNESİ SENİN</span><h1>Bir harfle başlar.<br><span>Seninle tamamlanır.</span></h1><p>İlk harfi dinle. Kelimeyi bul.<br>Tahminini söyle, kutucuklar konuşsun.</p><div class="sample" aria-label="Örnek kelime: ZAFER"><span class="correct">Z</span><span class="present">A</span><span>F</span><span class="correct">E</span><span class="present">R</span></div><div class="legend"><span><i class="correct"></i>Doğru yer</span><span><i class="present"></i>Başka yerde</span><span><i class="absent"></i>Kelimede yok</span></div></div>
    <form id="settings" class="settings card">
      <div class="card-heading"><span class="eyebrow">YENİ YARIŞMA</span><h2>Sahneye kim çıkıyor?</h2></div>
      <fieldset><legend>Oyun modu</legend><div class="mode-picker"><label><input type="radio" name="teams" value="1" checked><span>Tek kişi</span></label><label><input type="radio" name="teams" value="2"><span>2 takım</span></label><label><input type="radio" name="teams" value="3"><span>3 takım</span></label></div></fieldset>
      <div id="team-names" class="team-names"><label>Yarışmacı adı<input name="team1" maxlength="24" placeholder="Kelime ustası" autocomplete="off"></label><label hidden>2. takım adı<input name="team2" maxlength="24" placeholder="Mavi takım" autocomplete="off"></label><label hidden>3. takım adı<input name="team3" maxlength="24" placeholder="Mercan takım" autocomplete="off"></label></div>
      <div class="select-row"><label>Tahmin başına süre<select id="duration"><option value="20">20 saniye</option><option value="30" selected>30 saniye</option><option value="45">45 saniye</option><option value="60">60 saniye</option><option value="90">90 saniye</option></select></label><label>Yanıt yöntemi<select id="input-mode"><option value="voice">Mikrofon</option><option value="keyboard">Klavye</option></select></label></div>
      <p class="privacy" id="privacy">Mikrofon seçilirse sesiniz tarayıcının konuşma tanıma hizmetine gönderilebilir. HARFZADE ses kaydı veya kişisel veri saklamaz. Klavye ile de oynayabilirsiniz.</p>
      <button class="primary start" type="submit">Yarışmayı başlat <span>✦</span></button>
      <p class="setup-note">4 · 5 · 6 harfli turlar + çift puanlı final</p>
    </form>
  </section>
  <section id="game" class="game" hidden>
    <div class="game-top"><div><span id="round-label" class="eyebrow"></span><h1 id="turn-label"></h1></div><button id="restart" class="icon-button">Yeni yarışma</button></div>
    <div id="scores" class="scores" aria-label="Puan tablosu"></div>
    <div class="arena">
      <section class="board-panel card" aria-label="Kelime tahtası">
        <div class="board-top"><span id="word-info"></span><div id="timer" class="timer" role="timer" aria-label="Kalan tahmin süresi">—</div></div>
        <div id="clues" class="clues" aria-label="Açılan harfler"></div>
        <div id="board" class="board" role="group" aria-label="Tahminler"></div>
        <div class="legend"><span><i class="correct"></i>Doğru yer</span><span><i class="present"></i>Başka yerde</span><span><i class="absent"></i>Yok</span></div>
        <form id="guess-form" autocomplete="off"><label class="sr-only" for="guess">Kelime tahmininiz</label><div class="guess-row"><input id="guess" type="text" inputmode="text" autocapitalize="characters" spellcheck="false" placeholder="Tahminini yaz" aria-describedby="message"><button id="submit" type="submit" class="secondary">Gönder</button></div></form>
        <div class="play-controls"><button id="mic" class="primary">Mikrofonu aç</button><button id="keyboard" class="secondary">Klavye ile oyna</button><button id="hint" class="secondary">İpucu <small>−100</small></button></div>
        <p id="mic-status" class="mic-status" role="status"></p>
      </section>
      <aside class="host-panel card"><div class="host-heading"><span class="eyebrow">SANAL SUNUCUN</span><span id="host-state">Hazır</span></div><div class="host-avatar" id="host-avatar" aria-hidden="true"><div class="orb"><div class="eyes"><i></i><i></i></div><div class="mouth"></div></div><div class="orbit orbit-one"></div><div class="orbit orbit-two"></div></div><h2>Harflerin sesi.</h2><p id="message" role="status" aria-live="polite">HARFZADE’ye hoş geldin.</p><button id="repeat" class="icon-button">Sunucuyu tekrar dinle</button><button id="continue" class="primary" hidden>Sıradaki kelime</button><div class="host-foot"><span>✦</span> Her kelime yeni bir ihtimal.</div></aside>
    </div>
  </section>
  <section id="winner" class="winner card" hidden><span class="eyebrow">YARIŞMA TAMAMLANDI</span><div class="trophy" aria-hidden="true">✦</div><h1 id="winner-title"></h1><p id="winner-copy"></p><div id="final-scores" class="final-scores"></div><button id="play-again" class="primary">Bir yarışma daha</button><a href="/">ZYDEMLAK’a dön</a></section>
  <footer>HARFZADE <span>·</span> Özgün Türkçe kelime yarışması <span>·</span> <a href="/">ZYDEMLAK</a></footer>
</main>
<dialog id="rules"><div class="dialog-top"><h2>Nasıl oynanır?</h2><button id="rules-close" class="icon-button" aria-label="Kuralları kapat">Kapat</button></div><p>Her yarışmacı veya takım sırasıyla 4, 5 ve 6 harfli bir kelimeyi bulur. Ardından herkes 6 harfli çift puanlı finale katılır. Her kelime için 6 tahmin hakkı vardır. İlk harf ücretsizdir.</p><p><strong>Renkler:</strong> Yeşil harf doğru yerde, sarı harf kelimede başka bir yerde, gri harf kelimede yoktur. Aynı harfin tekrarları kelimedeki sayısına göre değerlendirilir.</p><p><strong>Puan:</strong> Harf sayısı × 100; ilkinden sonraki her tahmin −50; her ipucu −100. Kazanılan puan en az 50’dir. Finalde sonuç ikiye katlanır. Bulunamayan kelime 0 puandır. Eşit en yüksek puanda kazananlar birlikte ilan edilir.</p><p><strong>Süre:</strong> Her geçerli tahmin veya süre bitimi bir hakkı kullanır. Sonraki tahmin yeni süreyle başlar. Mikrofon modunda süre ancak mikrofon dinlemeye başladığında işler; sunucu konuşurken ve bağlantı beklenirken durur. Klavye modunda yazma alanı hazır olduğunda başlar. Hata sonrası kalan süre korunur.</p><p><strong>İpucu:</strong> İlk harf dışındaki bir harfi açar; son harf kapalı kalır. Tahmin hakkı tüketmez. Sunucu sesi kapatılabilir.</p><p><strong>Ses ve gizlilik:</strong> Türkçe konuşma tanıma ve sunucu sesi tarayıcı/cihaz desteğine bağlıdır. Android’de Chrome, iPhone’da Safari ile deneyin. Mikrofon için HTTPS, izin ve bazı tarayıcılarda internet gerekir. Sesiniz tarayıcının tanıma hizmetinde işlenebilir; site kayıt tutmaz. Adlar ve puanlar yalnız bu sayfanın belleğinde yaşar. Sekme değiştirildiğinde oyun duraklar; dönünce devam düğmesine dokunun.</p></dialog>
<noscript>HARFZADE’yi oynamak için tarayıcınızda JavaScript’i etkinleştirin.</noscript>
</body>
</html>
