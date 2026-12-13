<x-filament-panels::page>
    <div wire:poll.60s class="space-y-6">
        <x-filament::section>
            <x-slot name="heading">Paylaşım planı</x-slot>
            <p>Türkiye saatiyle 09.00 ve 19.00’da ikişer ilan hazırlanır. Yeni ilanlar sıranın sonuna girer.</p>
            <p class="mt-2">Bağlantıyı WhatsApp Durum’da metin olarak yayımlayın, ardından paylaşımı burada kaydedin.</p>
            <dl class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div><dt>Bugün</dt><dd>{{ $sharedToday }} / 4</dd></div>
                <div><dt>Son 7 gün</dt><dd>{{ $sharedWeek }} / 28</dd></div>
                <div><dt>Son 30 gün</dt><dd>{{ $sharedMonth }} / 120</dd></div>
                <div><dt>Sıradaki uygun ilan</dt><dd>{{ $available }}</dd></div>
            </dl>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">Bugünün bağlantıları</x-slot>
            <ul class="space-y-4">
                @forelse ($today as $share)
                    @php($url = route('listings.show', ['listing' => $share->listing->slug]))
                    <li wire:key="status-{{ $share->id }}" class="space-y-2 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                        <p>{{ $share->scheduled_at->timezone('Europe/Istanbul')->format('H.i') }} · {{ $share->listing->title }}</p>
                        <p class="break-all"><a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="underline">{{ $url }}</a></p>
                        <div class="flex flex-wrap gap-2">
                            <x-filament::button color="gray" type="button" x-data="{ copied: false }"
                                x-on:click="await navigator.clipboard.writeText(@js($url)); copied = true">
                                <span x-text="copied ? 'Kopyalandı' : 'Bağlantıyı kopyala'">Bağlantıyı kopyala</span>
                            </x-filament::button>
                            <x-filament::button type="button" wire:click="markShared({{ $share->id }})"
                                wire:confirm="Bu ilanı WhatsApp Durum’da yayımladınız mı?">
                                Paylaşıldı
                            </x-filament::button>
                        </div>
                    </li>
                @empty
                    <li>Bugün bekleyen paylaşım yok.</li>
                @endforelse
            </ul>
        </x-filament::section>

        @if ($overdue->isNotEmpty())
            <x-filament::section>
                <x-slot name="heading">Önceki günlerden onay bekleyenler</x-slot>
                <ul class="space-y-4">
                    @foreach ($overdue as $share)
                        <li wire:key="overdue-status-{{ $share->id }}" class="space-y-2">
                            <p>{{ $share->scheduled_at->timezone('Europe/Istanbul')->format('d.m.Y H.i') }} · {{ $share->listing->title }}</p>
                            <div class="flex flex-wrap gap-2">
                                <x-filament::button type="button" wire:click="markShared({{ $share->id }})"
                                    wire:confirm="Bu ilanı WhatsApp Durum’da yayımladınız mı?">
                                    Paylaşıldı
                                </x-filament::button>
                                <x-filament::button type="button" color="gray" wire:click="returnToQueue({{ $share->id }})"
                                    wire:confirm="Bu ilanın hiç paylaşılmadığını doğruluyor musunuz?">
                                    Sıraya geri al
                                </x-filament::button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
