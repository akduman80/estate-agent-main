<x-layouts.modern title="Danışmanlık Talebi | ZYDEMLAK" description="Danışmanlık talebine cevap">
    @php
        $businessName = $consultantRequest->business?->businessDisplayName() ?? 'Emlak işletmesi';
    @endphp
    <main class="flex-1 bg-slate-50">
        <section class="mx-auto max-w-xl px-4 py-12 sm:px-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8" data-consultant-request>
                <p class="text-xs font-bold uppercase tracking-wider text-orange-500">Danışmanlık talebi</p>
                <h1 class="mt-2 text-xl font-extrabold text-blue-950">{{ $businessName }}</h1>
                <p class="mt-3 text-sm text-slate-600">{{ $businessName }} sizi danışmanı olarak eklemek istiyor. Kabul ederseniz üyelik türünüz <strong>Danışman</strong> olur ve bu işletmeye bağlanırsınız. Daha önce bireysel olarak verdiğiniz ilanlar sizde kalır.</p>

                @if($result === 'accepted')
                    <div class="mt-5 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-900" role="status">
                        <p class="font-bold"><i class="fa-solid fa-circle-check mr-1"></i>Talebi kabul ettiniz.</p>
                        <p class="mt-1">Artık {{ $businessName }} danışmanısınız.</p>
                    </div>
                @elseif($result === 'rejected')
                    <div class="mt-5 rounded-xl bg-slate-100 p-4 text-sm text-slate-800" role="status">Talebi reddettiniz. Üyeliğiniz değişmedi.</div>
                @elseif($errors->has('request'))
                    <div class="mt-5 rounded-xl bg-red-50 p-4 text-sm text-red-800" role="alert">{{ $errors->first('request') }}</div>
                @endif

                @if($consultantRequest->isOpen() && ! $result)
                    <p class="mt-4 text-xs text-slate-500">Son geçerlilik: {{ $consultantRequest->expires_at->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</p>
                    {{-- Renk ve yerleşim satır içi: derlenmiş site CSS'i yeniden üretilmeden her ekranda görünür. --}}
                    <div class="mt-6" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,11rem),1fr));gap:.75rem">
                        <form method="post" action="{{ route('consultant-requests.accept', $consultantRequest) }}">
                            @csrf
                            <button type="submit" data-accept class="inline-flex w-full items-center justify-center gap-2 rounded-xl px-5 py-3 text-sm font-bold shadow"
                                style="background:#f97316;color:#fff;{{ $intent === 'ret' ? 'opacity:.85;' : '' }}">
                                <i class="fa-solid fa-check"></i>Kabul et
                            </button>
                        </form>
                        <form method="post" action="{{ route('consultant-requests.reject', $consultantRequest) }}">
                            @csrf
                            <button type="submit" data-reject class="inline-flex w-full items-center justify-center gap-2 rounded-xl px-5 py-3 text-sm font-bold"
                                style="{{ $intent === 'ret' ? 'background:#dc2626;color:#fff;border:1px solid #dc2626' : 'background:#fff;color:#334155;border:1px solid #cbd5e1' }}">
                                <i class="fa-solid fa-xmark"></i>Reddet
                            </button>
                        </form>
                    </div>
                @elseif(! $result && ! $errors->has('request'))
                    <div class="mt-5 rounded-xl bg-slate-100 p-4 text-sm text-slate-700" role="status">Bu talep artık geçerli değil ({{ mb_strtolower($consultantRequest->statusLabel()) }}).</div>
                @endif
            </div>
        </section>
    </main>
</x-layouts.modern>
