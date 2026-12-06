@props(['listing', 'compact' => false])

@php
    $term = \App\Support\ListingTerm::for($listing);
    $toneClass = match ($term['tone']) {
        'danger' => 'text-red-600',
        'warning' => 'text-orange-500',
        default => 'text-slate-700',
    };
    $published = \App\Support\ListingTerm::date($term['published_at']);
    $expires = $term['unlimited'] ? 'Süresiz' : \App\Support\ListingTerm::date($term['expires_at']);
@endphp

@if($compact)
    <p {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] leading-4 text-slate-500']) }} data-listing-term="{{ $term['state'] }}" title="Yayın: {{ $published }} · Bitiş: {{ $expires }}">
        <span><i class="fa-regular fa-calendar mr-1 text-orange-500" aria-hidden="true"></i>{{ $published }}</span>
        <span aria-hidden="true">·</span>
        @if($term['unlimited'])
            <strong class="font-bold {{ $toneClass }}">Süresiz</strong>
        @else
            <span>Bitiş: {{ $expires }}</span>
            <span aria-hidden="true">·</span>
            <strong class="font-bold {{ $toneClass }}">{{ $term['label'] }}</strong>
        @endif
    </p>
@else
    <dl {{ $attributes->merge(['class' => 'grid grid-cols-3 gap-2 rounded-xl border border-slate-200 bg-white p-3 text-center text-xs']) }} data-listing-term="{{ $term['state'] }}">
        <div><dt class="text-slate-500">Yayın tarihi</dt><dd class="mt-0.5 font-bold text-slate-800">{{ $published }}</dd></div>
        <div><dt class="text-slate-500">Bitiş tarihi</dt><dd class="mt-0.5 font-bold text-slate-800">{{ $expires }}</dd></div>
        <div><dt class="text-slate-500">Kalan süre</dt><dd class="mt-0.5 font-bold {{ $toneClass }}">{{ $term['unlimited'] ? 'Süresiz' : ($term['days_left'] !== null && $term['state'] === 'active' ? $term['days_left'].' gün' : $term['label']) }}</dd></div>
    </dl>
@endif
