@php
    $calendar = app(\App\Services\GiftOccasionCalendar::class);
    $bundle = $calendar->bundle();
    $occasion = $calendar->active($bundle, now('Europe/Istanbul')->toDateString())[0] ?? null;
    $memorial = ($occasion['memorial'] ?? false) || ($occasion['theme'] ?? '') === 'respect';
    $dentists = ($occasion['id'] ?? '') === 'fixed-11-22';
    $wa = fn($message) => 'https://wa.me/905303607769?text='.rawurlencode($message);
    $generalUrl = $wa('Merhaba, kişiye özel baskı ve hediye siparişi vermek istiyorum.');
    $logoUrl = app(\App\Services\SiteLogoService::class)->url('fe-assets/assets/img/zydemlak-logo-transparent.png');
    $products = [
        ['mug', 'Kupa Bardak', '250 TL', 'Aile fotoğrafı baskılı beyaz kupa.', false],
        ['coffee', 'Türk Kahvesi Takımı', '2 ve 6 kişilik', 'Çiçek desenli Türk kahvesi takımı.', false],
        ['textile', 'Tişört · Sweatshirt', 'Fiyat için yazın', 'Baskılı tişört ve sweatshirt.', true],
        ['towel', 'Havlu', 'Fiyat için yazın', 'İsme özel beyaz havlu.', true],
        ['magnet', 'Magnet', 'Büyük ve küçük', 'İki boy fotoğraf magneti.', false],
        ['polo', 'Gömlek · Polo', 'Fiyat için yazın', 'Baskılı beyaz polo yaka gömlek.', true],
    ];
@endphp
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Ziyade Hediye | Kişiye Özel Baskı · Osmaniye</title>
    <meta name="description" content="Kişiye özel kupa, kahve takımı, tekstil, havlu ve magnet baskısı. Osmaniye içinde elden teslim, peşin ödeme. Kargo yok.">
    <link rel="stylesheet" href="{{ asset('css/gift-reference.css') }}?v={{ filemtime(public_path('css/gift-reference.css')) }}">
    <script src="{{ asset('js/gift-reference.js') }}?v={{ filemtime(public_path('js/gift-reference.js')) }}" defer></script>
</head>
<body class="gift-reference">
    <header class="gift-header"><div class="gift-header-inner">
        <a class="gift-brand" href="https://www.zydemlak.com/" aria-label="ZYD Emlak ana sayfa"><img src="{{ $logoUrl }}" alt="ZYD Emlak" decoding="async"></a>
        <a class="gift-button gift-header-wa" href="{{ $generalUrl }}" target="_blank" rel="noopener noreferrer">WhatsApp</a>
    </div></header>
    <main>
        <section class="gift-hero" aria-labelledby="gift-heading"><div class="gift-content">
            <h1 id="gift-heading">Fotoğrafınız, adınız veya logonuz <span>hediyeye dönüşsün.</span></h1>
            <p class="gift-intro">Kupa, kahve takımı, tişört, havlu ve magnet üzerine kişiye özel baskı. Tasarımınızı WhatsApp’tan gönderin, biz basalım.</p>
            <a class="gift-button gift-hero-wa" href="{{ $generalUrl }}" target="_blank" rel="noopener noreferrer">WhatsApp’tan Yaz</a>
            <p class="gift-terms">Osmaniye içinde elden teslim · Peşin ödeme · Kargo yok</p>
        </div></section>
        <div class="gift-content gift-body">
            <section class="gift-prices" aria-label="Baskı fiyatları">
                <div class="gift-price"><span>Kupa bardak</span><strong>250 TL</strong><span>Baskı dahil</span></div>
                <div class="gift-price gift-price-textile"><span>Kendi tekstiliniz</span><strong>200 TL</strong><span>A4 baskı</span></div>
            </section>
            <section class="gift-catalog" aria-labelledby="catalog-heading">
                <h2 id="catalog-heading">Ne bastırmak istersiniz?</h2>
                <div class="gift-products">
                    @foreach($products as [$file, $name, $info, $alt, $contact])
                    <article class="gift-product">
                        <div class="gift-photo" @if(!is_file(public_path('images/gifts/reference/'.$file.'.webp'))) data-reference-missing="{{ $file }}" @endif>
                            @if(is_file(public_path('images/gifts/reference/'.$file.'.webp')))
                            <img src="{{ asset('images/gifts/reference/'.$file.'.webp') }}" alt="{{ $alt }}" width="860" height="270" @if($loop->index > 1) loading="lazy" @endif decoding="async">
                            @endif
                        </div>
                        <div class="gift-product-copy">
                        @if($contact)<a href="{{ $wa('Merhaba, '.$name.' baskısı için fiyat bilgisi almak istiyorum.') }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $name }}: Fiyat için yazın"><h3>{{ $name }}</h3><span>{{ $info }}</span></a>@else<h3>{{ $name }}</h3><p>{{ $info }}</p>@endif
                        </div>
                    </article>
                    @endforeach
                </div>
            </section>
            <section class="gift-order" aria-labelledby="order-heading">
                <h2 id="order-heading">3 adımda sipariş</h2>
                <ol><li>Tasarımınızı WhatsApp’tan gönderin</li><li>Önizlemeyi onaylayın</li><li>Osmaniye’de elden teslim alın</li></ol>
            </section>
            @if($bundle['enabled'])
            <section class="gift-occasion {{ $memorial ? 'gift-memorial' : '' }}" aria-labelledby="occasion-heading">
                <p class="gift-occasion-date">{{ $occasion && isset($occasion['date']) ? ($memorial ? 'ANMA GÜNÜ' : 'YAKLAŞAN ÖZEL GÜN').' · '.mb_strtoupper(\Carbon\CarbonImmutable::parse($occasion['date'])->locale('tr')->translatedFormat('j F'), 'UTF-8') : 'YILIN HER GÜNÜ' }}</p>
                <h2 id="occasion-heading">{{ $occasion['title'] ?? 'Size özel hediyeler' }}</h2>
                <p class="gift-occasion-copy">{{ $dentists ? 'İsme özel teşekkür hediyesi hazırlayalım.' : ($occasion['copy'] ?? 'Fotoğrafınızla, adınızla, size özel.') }}</p>
                @unless($memorial)<a class="gift-button gift-occasion-wa" href="{{ $wa('Merhaba, '.($occasion['title'] ?? 'kişiye özel').' hediyesi için sipariş vermek istiyorum.') }}" target="_blank" rel="noopener noreferrer">Bu gün için sipariş ver</a>@endunless
            </section>
            @endif
            <details class="gift-calendar">
                <summary>Tüm özel günler takvimi — <span data-calendar-state>Aç ▾</span></summary>
                <div class="gift-calendar-body">
                    <label>Yıl <select data-calendar-year aria-label="Takvim yılı">@foreach(range($bundle['year'], $bundle['year'] + 2) as $year)<option>{{ $year }}</option>@endforeach</select></label>
                    <div data-calendar-events>
                    @foreach(collect($bundle['events'])->filter(fn($event) => str_starts_with($event['date'], (string)$bundle['year']))->groupBy(fn($event) => substr($event['date'], 5, 2)) as $month => $events)
                        <h3>{{ \Carbon\CarbonImmutable::create($bundle['year'], (int)$month, 1)->locale('tr')->translatedFormat('F') }}</h3>
                        <ul>@foreach($events as $event)<li><time datetime="{{ $event['date'] }}">{{ substr($event['date'], 8, 2) }}</time> {{ $event['title'] }}</li>@endforeach</ul>
                    @endforeach
                    </div>
                    <p>Doğum günü ve evlilik yıl dönümü hediyeleri yıl boyunca.</p>
                    <p>Dinî tarihler: <a href="https://vakithesaplama.diyanet.gov.tr/" target="_blank" rel="noopener noreferrer">Diyanet İşleri Başkanlığı</a>.</p>
                </div>
            </details>
        </div>
    </main>
    <footer class="gift-sticky"><a class="gift-button" href="{{ $generalUrl }}" target="_blank" rel="noopener noreferrer">WhatsApp’tan Hemen Yaz</a></footer>
    <script type="application/json" data-gift-calendar>@json($bundle)</script>
</body>
</html>
