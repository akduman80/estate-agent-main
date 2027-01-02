<x-layouts.modern title="Projeler | ZYDEMLAK" description="İnşaat firmaları ve müteahhitlerden güncel konut ve ticari gayrimenkul projeleri.">
    <main class="flex-1 bg-slate-50">
        <section class="bg-blue-950 py-10 text-white">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <p class="text-xs font-bold uppercase tracking-[.2em] text-orange-400">Yeni yaşam ve yatırım alanları</p>
                <h1 class="mt-2 text-3xl font-extrabold">Projeler</h1>
                <p class="mt-3 max-w-2xl text-sm leading-6 text-blue-100">Müteahhit ve inşaat firmalarının devam eden veya tamamlanan projelerini keşfedin.</p>
            </div>
        </section>
        <section class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
            <div id="parcel-report-brand" hidden data-logo="{{ app(\App\Services\SiteLogoService::class)->url('fe-assets/assets/img/zydemlak-logo-transparent.png') }}" data-phone="{{ \App\Models\Setting::get('site_phone', '0530 360 77 69') }}"></div>
            @include('partials.projects-map-explorer')
            @include('partials.projects-map-legal-notice')
            @if(\App\Support\ParcelToolAccess::admin())
                <livewire:parcel-plan-manager />
            @endif
            <a href="{{ route('shared-map') }}" class="mb-4 inline-block font-bold text-blue-700">İlan ve proje haritasını aç</a>

            <form method="GET" action="{{ route('projects.index') }}" class="mb-8 grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-4" aria-label="Proje konum filtreleri">
                <label class="block text-xs font-bold text-slate-600">
                    <span class="mb-2 block"><i class="fa-solid fa-location-dot mr-1.5 text-slate-500"></i>İl</span>
                    <select name="city" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-semibold text-slate-700">
                        <option value="">Tümü</option>
                        @foreach($filterOptions['cities'] as $city)<option value="{{ $city }}" @selected(($filters['city'] ?? '') === $city)>{{ $city }}</option>@endforeach
                    </select>
                </label>
                <label class="block text-xs font-bold text-slate-600">
                    <span class="mb-2 block"><i class="fa-solid fa-building mr-1.5 text-slate-500"></i>İlçe</span>
                    <select name="district" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-semibold text-slate-700">
                        <option value="">Tümü</option>
                        @foreach($filterOptions['districts'] as $district)<option value="{{ $district }}" @selected(($filters['district'] ?? '') === $district)>{{ $district }}</option>@endforeach
                    </select>
                </label>
                <label class="block text-xs font-bold text-slate-600">
                    <span class="mb-2 block"><i class="fa-solid fa-house mr-1.5 text-slate-500"></i>Mahalle / Köy</span>
                    <select name="neighborhood" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm font-semibold text-slate-700">
                        <option value="">Tümü</option>
                        @foreach($filterOptions['neighborhoods'] as $neighborhood)<option value="{{ $neighborhood }}" @selected(($filters['neighborhood'] ?? '') === $neighborhood)>{{ $neighborhood }}</option>@endforeach
                    </select>
                </label>
                <div class="flex items-end gap-2">
                    <button type="submit" class="flex flex-1 items-center justify-center gap-2 rounded-xl bg-orange-500 px-5 py-3 text-sm font-extrabold text-white transition hover:bg-orange-600"><i class="fa-solid fa-magnifying-glass"></i>Filtrele</button>
                    @if(array_filter($filters))<a href="{{ route('projects.index') }}" class="rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold text-slate-600" aria-label="Filtreleri temizle"><i class="fa-solid fa-xmark"></i></a>@endif
                </div>
            </form>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @forelse($projects as $project)
                    <x-project-card :project="$project" />
                @empty
                    <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-slate-500 sm:col-span-2 lg:col-span-3">Henüz yayınlanmış proje bulunmuyor.</div>
                @endforelse
            </div>
            @if($projects->hasPages())<div class="mt-8">{{ $projects->links() }}</div>@endif
        </section>
    </main>

    @push('head')
        <script src="{{ asset('zyd-map/parcel-legal-notice.js') }}?v={{ filemtime(public_path('zyd-map/parcel-legal-notice.js')) }}" defer></script>
        <link rel="stylesheet" href="{{ asset('zyd-map/parcel-tools.css') }}?v={{ filemtime(public_path('zyd-map/parcel-tools.css')) }}">
        <script src="{{ asset('vendor/turf/turf.min.js') }}" defer></script>
        <script src="{{ asset('vendor/pdf-output/pdf-lib.min.js') }}" defer></script>
        <script src="{{ asset('zyd-map/parcel-geometry.js') }}?v={{ filemtime(public_path('zyd-map/parcel-geometry.js')) }}" defer></script>
        <script src="{{ asset('zyd-map/area-files.js') }}?v={{ filemtime(public_path('zyd-map/area-files.js')) }}" defer></script>
        <script src="{{ asset('zyd-map/area-tools.js') }}?v={{ filemtime(public_path('zyd-map/area-tools.js')) }}" defer></script>
        <script src="{{ asset('zyd-map/parcel-tools.js') }}?v={{ filemtime(public_path('zyd-map/parcel-tools.js')) }}" defer></script>
        <script src="{{ asset('zyd-map/parcel-plan.js') }}?v={{ filemtime(public_path('zyd-map/parcel-plan.js')) }}" defer></script>
        <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
        <link rel="stylesheet" href="{{ asset('zyd-map/projects-explorer.css') }}?v={{ filemtime(public_path('zyd-map/projects-explorer.css')) }}">
        <script src="{{ asset('vendor/leaflet/leaflet.js') }}" defer></script>
        <script src="{{ asset('zyd-map/projects-explorer.js') }}?v={{ filemtime(public_path('zyd-map/projects-explorer.js')) }}" defer></script>
    @endpush
</x-layouts.modern>
