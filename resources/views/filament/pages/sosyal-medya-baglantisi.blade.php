<x-filament-panels::page>
    <x-filament::section>
        <p class="text-sm text-gray-600 dark:text-gray-300">İlan sayfalarında yalnız size görünen <b>Tüm platformlarda paylaş</b> düğmesi, ilanı bu uygulamaya bağlı tüm hesaplarda (Instagram, Facebook, TikTok, LinkedIn, Threads, Telegram, X) ve açıksa WhatsApp Durum'da paylaşır. Paylaşım görseli, ilanın logolu paylaşım görselidir.</p>
    </x-filament::section>

    <form wire:submit="save" class="space-y-4">
        {{ $this->form }}
        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit">Kaydet</x-filament::button>
            <x-filament::button type="button" color="gray" wire:click="testConnection">Bağlantıyı dene</x-filament::button>
        </div>
    </form>

    @if(is_array($accounts))
        <x-filament::section heading="Uygulamadaki açık hesaplar">
            <ul class="space-y-1 text-sm">
                @forelse($accounts as $account)
                    <li>{{ $account['platform_ad'] ?? $account['platform'] }} · {{ $account['ad'] }}</li>
                @empty
                    <li class="text-gray-500">Açık hesap yok. Sosyal Medya uygulamasında Hesaplar sayfasından bağlayın.</li>
                @endforelse
            </ul>
        </x-filament::section>
    @endif
</x-filament-panels::page>
