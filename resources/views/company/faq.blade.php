@php
    $faqLd = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'FAQPage',
                '@id' => route('seo.faq').'#faq',
                'url' => route('seo.faq'),
                'inLanguage' => 'tr-TR',
                'dateModified' => $updatedAt?->toDateString(),
                'mainEntity' => collect($faqs)->map(fn ($faq) => [
                    '@type' => 'Question',
                    'name' => $faq['question'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => \App\Support\Seo\FaqContent::plainAnswer($faq)],
                ])->all(),
            ],
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Anasayfa', 'item' => route('home')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Sık Sorulan Sorular', 'item' => route('seo.faq')],
                ],
            ],
        ],
    ];
@endphp

<x-layouts.modern title="Sık Sorulan Sorular | ZİYADE EMLAK" description="Osmaniye'de ev ve arsa alırken dikkat edilecekler, ada parsel sorgulama, EİDS, emlak yetkilendirmesi ve kira artışı hesaplama hakkında sık sorulan sorular.">
    @push('head')
        <script type="application/ld+json">{!! json_encode($faqLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endpush

    <main class="flex-1">
        <section class="bg-blue-950 py-12 text-center text-white sm:py-16">
            <div class="mx-auto max-w-3xl px-4 sm:px-6">
                <p class="text-xs font-bold uppercase tracking-[0.25em] text-orange-400">ZİYADE EMLAK</p>
                <h1 class="mt-3 text-3xl font-extrabold sm:text-4xl">Sık Sorulan Sorular</h1>
            </div>
        </section>

        <section class="mx-auto max-w-4xl space-y-4 px-4 py-10 sm:px-6 lg:px-8" data-company-faq>
            @foreach($faqs as $faq)
                <article id="{{ $faq['id'] }}" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-extrabold text-blue-950">{{ $faq['question'] }}</h2>
                    <div class="mt-3 space-y-3 text-sm leading-7 text-slate-700">
                        @foreach($faq['blocks'] as $block)
                            @isset($block['p'])<p>{{ $block['p'] }}</p>@endisset
                            @isset($block['ul'])
                                <ul class="list-disc space-y-1 pl-5">
                                    @foreach($block['ul'] as $item)<li>{{ $item }}</li>@endforeach
                                </ul>
                            @endisset
                        @endforeach
                    </div>
                    @if(! empty($faq['links']))
                        <p class="mt-3 text-sm">
                            @foreach($faq['links'] as $link)
                                <a href="{{ isset($link['route']) ? route($link['route']) : '#'.$link['anchor'] }}" class="font-bold text-orange-600 hover:text-orange-700">{{ $link['label'] }} →</a>@if(! $loop->last) · @endif
                            @endforeach
                        </p>
                    @endif
                    @if(! empty($faq['sources']))
                        <p class="mt-3 text-xs text-slate-500">Kaynak:
                            @foreach($faq['sources'] as $source)
                                <a href="{{ $source['url'] }}" target="_blank" rel="noopener noreferrer" class="text-orange-600 hover:text-orange-700">{{ $source['label'] }}</a>@if(! $loop->last), @endif
                            @endforeach
                        </p>
                    @endif
                </article>
            @endforeach

            <p class="pt-2 text-sm text-slate-600">Sorunuzun cevabını bulamadıysanız <a href="{{ route('contact') }}" class="font-bold text-orange-600 hover:text-orange-700">bize ulaşın</a>. <a href="{{ route('seo.about') }}" class="font-bold text-orange-600 hover:text-orange-700">Hakkımızda</a></p>
            @if($updatedAt)
                <p class="text-xs text-slate-500">Son güncelleme: {{ $updatedAt->format('d.m.Y') }}</p>
            @endif
        </section>
    </main>
</x-layouts.modern>
