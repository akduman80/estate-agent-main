<x-filament-panels::page>
    @php
        $colors = ['sent' => 'success', 'not_sent' => 'warning', 'retry' => 'info', 'failed' => 'danger'];
        $row = 'border-top:1px solid rgba(100,116,139,.2);padding:12px 0;display:flex;flex-wrap:wrap;gap:6px 16px;justify-content:space-between;align-items:flex-start';
        $muted = 'font-size:13px;color:#64748b;overflow-wrap:anywhere';
    @endphp

    <x-filament::section>
        <div style="display:flex;flex-wrap:wrap;gap:12px 32px;align-items:center">
            <div style="display:flex;gap:8px;align-items:center">Site maili:
                <x-filament::badge :color="$enabled ? 'success' : 'warning'">{{ $enabled ? 'Açık' : 'Kapalı' }}</x-filament::badge>
            </div>
            <div style="overflow-wrap:anywhere">Onay talepleri: <strong>{{ $approvalEmail }}</strong></div>
        </div>
        @unless($enabled)
            <p style="{{ $muted }};margin-top:8px">Mailler alıcılara gitmiyor. Ayar açıldığında bu dönemin mailleri sonradan gönderilmez.</p>
        @endunless
    </x-filament::section>

    <x-filament::section heading="Süre uyarısı gitmeyen ilanlar" description="Uyarı gidene kadar bu ilanlar sitenin 30 günlük süresi yüzünden kapanmaz ve silinmez. EİDS yetkisi biten ilan yine zamanında kalkar.">
        @forelse($waiting as $item)
            <div style="{{ $row }}">
                <div style="flex:1 1 260px;min-width:0">
                    <a href="{{ $item['url'] }}" style="font-weight:600;overflow-wrap:anywhere">#{{ $item['id'] }} {{ $item['title'] }}</a>
                    <p style="{{ $muted }}">{{ $item['owner'] }} · Site bitişi: {{ $item['date'] }} · {{ $item['state'] }}</p>
                </div>
                <div style="flex:1 1 260px;min-width:0">
                    <p style="font-size:14px">Gitmeyen uyarı: {{ $item['notice'] }}</p>
                    <p style="font-size:13px;color:#dc2626;overflow-wrap:anywhere">{{ $item['reason'] }}</p>
                </div>
            </div>
        @empty
            <p style="{{ $muted }}">Bekleyen uyarı yok.</p>
        @endforelse
    </x-filament::section>

    <x-filament::section heading="Son mailler" description="Son 30 günün en yeni 100 kaydı. Doğrulama kodları ve mail içerikleri kaydedilmez.">
        @forelse($events as $event)
            <div style="{{ $row }}">
                <div style="flex:1 1 260px;min-width:0">
                    <p style="font-weight:600;overflow-wrap:anywhere">{{ $event['kind'] }}: {{ $event['subject'] ?: '—' }}</p>
                    <p style="{{ $muted }}">{{ $event['at']->timezone('Europe/Istanbul')->format('d.m.Y H:i') }} · {{ $event['to'] ?: 'Alıcı yok' }}</p>
                    @if($event['error'])<p style="{{ $muted }}">{{ $event['error'] }}</p>@endif
                </div>
                <x-filament::badge :color="$colors[$event['status']] ?? 'gray'">{{ \App\Services\MailEvents::STATUSES[$event['status']] ?? $event['status'] }}</x-filament::badge>
            </div>
        @empty
            <p style="{{ $muted }}">Henüz kayıt yok.</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
