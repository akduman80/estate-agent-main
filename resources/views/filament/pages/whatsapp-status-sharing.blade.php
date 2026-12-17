<x-filament-panels::page>
    @php($stats = $this->stats())
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"><div class="text-sm text-gray-500">Bugünkü otomatik gönderim denemeleri</div><div class="text-2xl font-bold">{{ $stats['today'] }} / 4</div></div>
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"><div class="text-sm text-gray-500">Son 7 gün · Otomatik denemeler</div><div class="text-2xl font-bold">{{ $stats['week'] }} / 28</div></div>
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"><div class="text-sm text-gray-500">Son 30 gün · Otomatik denemeler</div><div class="text-2xl font-bold">{{ $stats['month'] }} / 120</div></div>
    </div>

    <form wire:submit="save" class="space-y-4">
        {{ $this->form }}
        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit">Kaydet</x-filament::button>
            <x-filament::button type="button" color="warning" wire:click="testShare" wire:confirm="Sıradaki 1 ilan şimdi WhatsApp Durum'unuzda paylaşılacak. Devam edilsin mi?">Şimdi 1 deneme paylaşımı yap</x-filament::button>
        </div>
    </form>

    <x-filament::section heading="Sıradaki ilanlar">
        <ol class="list-decimal space-y-1 pl-5 text-sm">
            @forelse($this->upcoming() as $listing)
                <li><a href="{{ route('listings.show', $listing->slug) }}" target="_blank" class="text-primary-600 hover:underline">{{ $listing->title }}</a></li>
            @empty
                <li class="list-none text-gray-500">Sırada ilan yok.</li>
            @endforelse
        </ol>
    </x-filament::section>

    <x-filament::section heading="Son paylaşımlar">
        <p class="mb-3 text-sm text-gray-500">Rehber ve geçerli adres sayıları Evolution kayıtlarına dayanır. Hedeflenen sayı, gönderim isteğindeki adresleri gösterir. Teslimat ve görüntülenme için WhatsApp doğrulaması gerekir.</p>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="text-gray-500">
                        <th class="py-2 pr-4">Tarih</th>
                        <th class="py-2 pr-4">Saat dilimi</th>
                        <th class="py-2 pr-4">İlan</th>
                        <th class="py-2 pr-4">Gönderim durumu</th>
                        <th class="py-2 pr-4">Rehber kaydı</th>
                        <th class="py-2 pr-4">Geçerli adres</th>
                        <th class="py-2 pr-4">Hedeflenen</th>
                        <th class="py-2 pr-4">Doğrulanan teslimat</th>
                        <th class="py-2 pr-4">Görüntülenme</th>
                        <th class="py-2 pr-4">Gönderim hatası</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($this->shares() as $share)
                    @php($metrics = $share->metrics())
                    <tr class="border-t border-gray-100 dark:border-white/10">
                        <td class="py-2 pr-4">{{ ($share->created_at ?? $share->shared_at)?->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</td>
                        <td class="py-2 pr-4">{{ $share->is_test ? 'Deneme' : ($share->slot ?? '-') }}</td>
                        <td class="py-2 pr-4">{{ $share->listing?->title ?? 'Silinmiş ilan' }}</td>
                        <td class="py-2 pr-4">{{ ['accepted' => 'WhatsApp kabul etti', 'sending' => 'Gönderiliyor', 'uncertain' => 'Belirsiz', 'failed' => 'Gönderilemedi'][$share->status] ?? ($share->shared_at ? 'Elle kaydedildi' : '—') }}</td>
                        <td class="py-2 pr-4">{{ $metrics['contact_count'] ?? 'Ölçülmedi' }}</td>
                        <td class="py-2 pr-4">{{ $metrics['valid_count'] ?? 'Ölçülmedi' }}</td>
                        <td class="py-2 pr-4">{{ $metrics['target_count'] ?? 'Ölçülmedi' }}</td>
                        <td class="py-2 pr-4">{{ $metrics['delivery_count'] ?? 'Doğrulanamadı' }}</td>
                        <td class="py-2 pr-4">{{ $metrics['view_count'] ?? 'Doğrulanamadı' }}</td>
                        <td class="py-2 pr-4">{{ match ($share->error_code) {
                            'unreported_status_groups' => 'WhatsApp mesaj kimliği döndü (eski kayıt; o zaman sonuç belirsiz sayılıyordu).',
                            'provider_message_error' => 'Evolution mesaj hatası bildirdi.',
                            'send_connection_error' => 'Gönderim sırasında Evolution bağlantısı koptu; Durum kişilere ulaşmamış olabilir.',
                            'audience_connection_error' => 'Evolution’a ulaşılamadı; gönderim yapılmadı, sonraki saatte yeniden denenir.',
                            'no_status_recipients' => 'Rehberde Durum gönderilecek kayıtlı kişi bulunamadı.',
                            'status_privacy_not_verified' => 'WhatsApp Durum gizliliği doğrulanamadı; gönderim yapılmadı.',
                            'unverified_evolution_version' => 'Evolution sürümü doğrulanamadı; gönderim yapılmadı.',
                            default => $share->error_code ?? '—',
                        } }}</td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="py-3 text-gray-500">Henüz paylaşım yok.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
