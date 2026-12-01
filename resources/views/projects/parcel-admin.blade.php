<x-layouts.modern title="Bölge m² Fiyatları | ZYDEMLAK">
    <link rel="stylesheet" href="{{ asset('zyd-map/parcel-tools.css') }}?v={{ filemtime(public_path('zyd-map/parcel-tools.css')) }}">
    <main class="mx-auto w-full max-w-7xl px-4 py-8"><livewire:parcel-region-prices /></main>
</x-layouts.modern>
