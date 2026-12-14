<x-filament-panels::page>
    @if($warning = $this->calendarWarning())
        <div class="rounded-xl bg-warning-50 p-4 text-sm text-warning-700 ring-1 ring-warning-600/20">{{ $warning }}</div>
    @endif

    <form wire:submit="save" class="space-y-4">
        {{ $this->form }}
        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit">Kaydet</x-filament::button>
            <x-filament::button type="button" color="gray" wire:click="previewNext" wire:loading.attr="disabled">Sıradaki özel günün videosunu önizle</x-filament::button>
        </div>
    </form>

    @if($previewUrl)
        <x-filament::section heading="Önizleme (paylaşılmadı)">
            <video src="{{ $previewUrl }}" controls playsinline class="mx-auto max-h-[70vh] rounded-xl"></video>
        </x-filament::section>
    @endif

    <x-filament::section heading="Yaklaşan özel günler">
        <ul class="space-y-1 text-sm">
            @forelse($this->upcoming() as $day)
                <li><span class="font-semibold">{{ \Carbon\Carbon::parse($day['date'])->locale('tr')->translatedFormat('d F Y l') }} {{ $day['time'] }}</span> · {{ $day['title'] }}</li>
            @empty
                <li class="text-gray-500">Yaklaşan özel gün yok.</li>
            @endforelse
        </ul>
    </x-filament::section>

    <x-filament::section heading="Son paylaşımlar">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr class="text-gray-500"><th class="py-2 pr-4">Tarih</th><th class="py-2 pr-4">Gün</th><th class="py-2 pr-4">WhatsApp</th><th class="py-2 pr-4">Instagram</th><th class="py-2 pr-4">Facebook</th></tr></thead>
                <tbody>
                @forelse($this->logEntries() as $row)
                    <tr class="border-t border-gray-100 dark:border-white/10">
                        <td class="py-2 pr-4">{{ $row['at'] ?? '-' }}</td>
                        <td class="py-2 pr-4">@if(!empty($row['video']))<a href="{{ $row['video'] }}" target="_blank" class="text-primary-600 hover:underline">{{ $row['title'] ?? '' }}</a>@else{{ $row['title'] ?? '' }}@endif {{ !empty($row['error']) ? '('.$row['error'].')' : '' }}</td>
                        <td class="py-2 pr-4">{{ $row['whatsapp'] ?? '-' }}</td>
                        <td class="py-2 pr-4">{{ $row['instagram'] ?? '-' }}</td>
                        <td class="py-2 pr-4">{{ $row['facebook'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-3 text-gray-500">Henüz paylaşım yok.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
