<x-layouts.modern title="İlanı Yenile | ZYDEMLAK" description="İlan süresini yenileme">
    <main class="flex-1 bg-slate-50">
        <section class="mx-auto max-w-xl px-4 py-12 sm:px-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <p class="text-xs font-bold uppercase tracking-wider text-orange-500">İlan No: {{ str_pad((string) $listing->getKey(), 8, '0', STR_PAD_LEFT) }}</p>
                <h1 class="mt-2 text-xl font-extrabold text-blue-950">{{ $listing->title }}</h1>

                @if($renewed)
                    <div class="mt-5 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-900" role="status">
                        <p class="font-bold"><i class="fa-solid fa-circle-check mr-1"></i>İlanınız yenilendi.</p>
                        <p class="mt-1">Yeni bitiş tarihi: <strong>{{ \App\Support\ListingTerm::date($listing->expires_at) }}</strong></p>
                    </div>
                @elseif($error)
                    <div class="mt-5 rounded-xl bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $error }}</div>
                @elseif($canRenew)
                    <x-listing-term :listing="$listing" class="mt-5" />
                    <form method="post" action="{{ $action }}" class="mt-6" data-renew-form>
                        @csrf
                        <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-orange-500 px-5 py-3 text-sm font-bold text-white shadow transition hover:bg-orange-600">
                            <i class="fa-solid fa-rotate-right"></i>İlanı Yenile (30 gün)
                        </button>
                    </form>
                    <script>
                        // Kullanıcı bağlantıya tıkladığında yenileme tek adımda tamamlanır; JavaScript çalıştırmayan e-posta tarayıcıları ilanı yenilemez.
                        document.querySelector('[data-renew-form]')?.requestSubmit();
                    </script>
                @else
                    <div class="mt-5 rounded-xl bg-slate-100 p-4 text-sm text-slate-700">
                        Bu ilan şu anda bu bağlantıyla yenilenemez. Ayrıntılar için İlanlarım panelini açın.
                    </div>
                @endif

                <a href="{{ url('/portal') }}" class="mt-6 inline-block text-sm font-bold text-orange-600 hover:text-orange-700">İlanlarım paneline git</a>
            </div>
        </section>
    </main>
</x-layouts.modern>
