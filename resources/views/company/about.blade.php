@php
    $origin = rtrim(preg_replace('~^http:~', 'https:', (string) config('app.url')), '/');
    $phoneHref = preg_replace('/[^0-9+]/', '', $phone);
    $social = $company['social'] ?? [];
    $aboutLd = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'AboutPage',
                '@id' => route('seo.about').'#webpage',
                'url' => route('seo.about'),
                'name' => 'Hakkımızda | ZİYADE EMLAK',
                'inLanguage' => 'tr-TR',
                'about' => ['@id' => $origin.'/#organization'],
                'dateModified' => $updatedAt?->toDateString(),
            ],
            array_filter([
                '@type' => 'RealEstateAgent',
                '@id' => $origin.'/#organization',
                'name' => 'Ziyade Emlak',
                'alternateName' => 'ZYDEMLAK',
                'url' => $origin.'/',
                'telephone' => '+90 530 360 77 69',
                'email' => $email,
                'address' => [
                    '@type' => 'PostalAddress',
                    'streetAddress' => 'Kazım Karabekir Mah., Beycioğlu Ali Ağa Cad. No: 100/A',
                    'addressLocality' => 'Merkez',
                    'addressRegion' => 'Osmaniye',
                    'postalCode' => '80010',
                    'addressCountry' => 'TR',
                ],
                'areaServed' => collect(['Merkez', 'Kadirli', 'Düziçi', 'Bahçe', 'Hasanbeyli', 'Sumbas', 'Toprakkale'])
                    ->map(fn ($district) => ['@type' => 'AdministrativeArea', 'name' => $district.', Osmaniye'])->all(),
                'sameAs' => array_values($social) ?: null,
            ]),
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Anasayfa', 'item' => route('home')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Hakkımızda', 'item' => route('seo.about')],
                ],
            ],
        ],
    ];
@endphp

<x-layouts.modern title="Hakkımızda | ZİYADE EMLAK" description="ZİYADE EMLAK, Osmaniye merkezli emlak işletmesidir. Osmaniye ve ilçelerinde satılık ve kiralık ilanlar, adres, telefon ve çalışma saatleri.">
    @push('head')
        <script type="application/ld+json">{!! json_encode($aboutLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endpush

    <main class="flex-1">
        <section class="bg-blue-950 py-12 text-center text-white sm:py-16">
            <div class="mx-auto max-w-3xl px-4 sm:px-6">
                <p class="text-xs font-bold uppercase tracking-[0.25em] text-orange-400">ZİYADE EMLAK</p>
                <h1 class="mt-3 text-3xl font-extrabold sm:text-4xl">Hakkımızda</h1>
            </div>
        </section>

        <section class="mx-auto max-w-4xl space-y-8 px-4 py-10 text-sm leading-7 text-slate-700 sm:px-6 lg:px-8" data-company-about>
            <div class="space-y-4">
                <p>ZİYADE EMLAK, Osmaniye merkezli bir emlak işletmesidir. İnternet sitemiz www.zydemlak.com'da Osmaniye ve ilçelerindeki satılık ve kiralık daire, müstakil ev, arsa, tarla ve iş yeri ilanlarını yayımlıyoruz. ZYDEMLAK, Ziyade Emlak'ın kısa adıdır.</p>
                <p>İşletmemiz {{ $company['legal_owner'] ?? 'İlhan Akduman' }} adına kayıtlıdır ve Ticaret Bakanlığı'nın verdiği Taşınmaz Ticareti Yetki Belgesine sahiptir @if(filled($company['license_number'] ?? null))(Belge no: <span data-license-number>{{ $company['license_number'] }}</span>)@endif.</p>
            </div>

            <div>
                <h2 class="text-xl font-extrabold text-blue-950">Neler yapıyoruz</h2>
                <ul class="mt-3 list-disc space-y-2 pl-5">
                    <li>Satılık ve kiralık taşınmazlarda alıcı, satıcı, kiracı ve mal sahiplerine aracılık ediyoruz.</li>
                    <li>Tapulu taşınmazlarda ilanları, Ticaret Bakanlığı'nın Elektronik İlan Doğrulama Sistemi (EİDS) üzerinden mal sahibinin verdiği yetkiyle yayımlıyoruz. Her ilanın doğrulama durumu ilanın kendi sayfasında gösterilir.</li>
                    <li><a href="{{ route('projects.index') }}" class="font-bold text-orange-600 hover:text-orange-700">Projeler</a> sayfamızda konut projelerini harita üzerinde ada, parsel ve konum bilgileriyle gösteriyoruz.</li>
                    <li>ZYDEMLAK UltraPro mobil uygulamamızla harita ve parsel araçlarını telefondan kullanmayı sağlıyoruz.</li>
                    <li><a href="{{ route('blogs.index') }}" class="font-bold text-orange-600 hover:text-orange-700">Emlak Haberleri</a> bölümünde gayrimenkulle ilgili güncel gelişmeleri paylaşıyoruz.</li>
                </ul>
            </div>

            <div>
                <h2 class="text-xl font-extrabold text-blue-950">Hizmet bölgemiz</h2>
                <p class="mt-3">Osmaniye Merkez, Kadirli, Düziçi, Bahçe, Hasanbeyli, Sumbas ve Toprakkale.</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <h2 class="text-xl font-extrabold text-blue-950">İletişim</h2>
                <ul class="mt-3 space-y-2">
                    <li><b>Adres:</b> Kazım Karabekir Mah., Beycioğlu Ali Ağa Cad. No: 100/A, 80010 Merkez / Osmaniye</li>
                    <li><b>Telefon:</b> <a href="tel:{{ $phoneHref }}" class="text-orange-600 hover:text-orange-700">{{ $phone }}</a></li>
                    @if(filled($company['whatsapp'] ?? null))<li><b>WhatsApp:</b> {{ $company['whatsapp'] }}</li>@endif
                    <li><b>E-posta:</b> <a href="mailto:{{ $email }}" class="text-orange-600 hover:text-orange-700">{{ $email }}</a></li>
                    @if(filled($company['opening_hours'] ?? null))<li><b>Çalışma saatleri:</b> {{ $company['opening_hours'] }}</li>@endif
                    @foreach($social as $network => $url)
                        <li><b>{{ $network }}:</b> <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="break-all text-orange-600 hover:text-orange-700">{{ $url }}</a></li>
                    @endforeach
                </ul>
                <p class="mt-4"><a href="{{ route('seo.faq') }}" class="font-bold text-orange-600 hover:text-orange-700">Sık sorulan sorular</a> · <a href="{{ route('contact') }}" class="font-bold text-orange-600 hover:text-orange-700">İletişim sayfası</a></p>
            </div>

            @if($updatedAt)
                <p class="text-xs text-slate-500">Son güncelleme: {{ $updatedAt->format('d.m.Y') }}</p>
            @endif
        </section>
    </main>
</x-layouts.modern>
