@php
    $occasionBundle = $occasionBundle ?? app(\App\Services\GiftOccasionCalendar::class)->bundle();
    $occasionPreview = $occasionPreview ?? false;
@endphp
@if($occasionBundle['enabled'])
<link rel="stylesheet" href="{{ asset('css/gift-occasions.css') }}?v={{ filemtime(public_path('css/gift-occasions.css')) }}">
<section class="gift-occasions" data-gift-occasions data-preview="{{ $occasionPreview ? 'true' : 'false' }}" aria-labelledby="occasions-heading">
    <header class="go-heading"><h2 id="occasions-heading">365 Gün Özel Günler ve Hediyeler</h2><span class="go-location">Osmaniye’de size özel</span></header>
    <div class="go-stage" aria-roledescription="slayt gösterisi" aria-label="Özel günler reklamları">
        <div class="go-slides" data-slides>
            @php($firstOccasion = app(\App\Services\GiftOccasionCalendar::class)->active($occasionBundle, now('Europe/Istanbul')->toDateString())[0] ?? null)
            @if($firstOccasion)
            <article class="go-slide go-theme-{{ $firstOccasion['theme'] }} {{ $firstOccasion['respect'] ? 'go-respect' : '' }} {{ mb_strlen($firstOccasion['title']) > 32 ? 'go-title-long' : '' }} go-art-only is-current"><div class="go-copy"><div class="go-kicker"><span class="go-countdown">{{ isset($firstOccasion['date']) ? \Carbon\CarbonImmutable::parse($firstOccasion['date'])->locale('tr')->translatedFormat('j F') : 'Yılın her günü' }}</span></div><h3>{{ $firstOccasion['title'] }}</h3><p>{{ $firstOccasion['copy'] }}</p></div><div class="go-visual"><img class="go-art" src="{{ $firstOccasion['art_url'] ?? '/images/gift-occasions/showcase/celebrate.webp' }}" alt="{{ $firstOccasion['title'] }} için özgün reklam tasarımı" width="640" height="640"></div></article>
            @endif
        </div>
        <div class="go-controls" data-controls hidden><span class="go-position" data-position aria-live="off"></span><div><button type="button" data-previous aria-label="Önceki reklam" title="Önceki reklam"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg></button><button type="button" data-pause aria-pressed="false" aria-label="Hareketi durdur" title="Hareketi durdur"></button><button type="button" data-next aria-label="Sonraki reklam" title="Sonraki reklam"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg></button></div></div>
    </div>
    <p class="go-status" data-status role="status" aria-live="polite"></p>
    <button class="go-return" type="button" data-return hidden>Bugünün reklamlarına dön</button>
    <p class="go-terms">Osmaniye içi elden teslim · Peşin ödeme · Kargo hizmetimiz bulunmamaktadır.</p>
    <details class="go-calendar" data-calendar>
        <summary>Özel günler takvimi<span class="go-calendar-summary-note">Yılı ve tasarımları keşfedin</span></summary>
        <div class="go-calendar-body">
        <header class="go-calendar-heading"><h3>Yıllık özel günler</h3><label>Yıl <select data-year aria-label="Takvim yılı">@foreach(range($occasionBundle['year'], $occasionBundle['year'] + 2) as $y)<option value="{{ $y }}">{{ $y }}</option>@endforeach</select></label></header>
        <p class="go-calendar-help">Bir güne dokunarak tasarımını inceleyin. Önizleme, otomatik yayın takvimini değiştirmez.</p>
        <p class="go-calendar-warning" data-calendar-warning hidden>Bu yılın dinî takvimi henüz doğrulanmadı. Tarihler tahmin edilmez; resmî takvim doğrulandığında eklenir.</p>
        <div class="go-months" data-months>
            @foreach(collect($occasionBundle['events'])->filter(fn($e) => str_starts_with($e['date'], (string) $occasionBundle['year']))->groupBy(fn($e) => substr($e['date'], 5, 2)) as $month => $days)
            <details><summary>{{ \Carbon\CarbonImmutable::create($occasionBundle['year'], (int) $month, 1)->locale('tr')->translatedFormat('F') }} <span>{{ count($days) }} özel gün</span></summary><ul>@foreach($days as $day)<li><time datetime="{{ $day['date'] }}">{{ substr($day['date'], 8, 2) }}</time> {{ $day['title'] }}</li>@endforeach</ul></details>
            @endforeach
        </div>
        <p class="go-calendar-note">Anneler Günü: mayısın ikinci pazarı. Babalar Günü: haziranın üçüncü pazarı. Dinî tarihler: <a href="https://vakithesaplama.diyanet.gov.tr/" target="_blank" rel="noopener noreferrer">Diyanet İşleri Başkanlığı</a>. Doğum günü ve evlilik yıl dönümü hediyeleri yıl boyunca.</p>
        </div>
    </details>
    <script type="application/json" data-occasion-data>@json($occasionBundle)</script>
</section>
<script src="{{ asset('js/gift-occasions.js') }}?v={{ filemtime(public_path('js/gift-occasions.js')) }}" defer></script>
@endif
