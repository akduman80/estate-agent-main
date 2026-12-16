<x-filament-panels::page>
    @php
        $report = $this->seoReport();
        $audit = $report['audit'];
        $statusText = ['pass' => 'Tamam', 'warn' => 'Geliştirilebilir', 'fail' => 'Eksik', 'no_data' => 'Veri yok'];
        $statusColor = ['pass' => '#059669', 'warn' => '#d97706', 'fail' => '#dc2626', 'no_data' => '#64748b'];
    @endphp

    <x-filament::section>
        <div style="display:flex;flex-wrap:wrap;gap:24px;align-items:center;justify-content:space-between">
            <div>
                <p style="font-size:13px;color:#64748b">ZİYADE EMLAK Dahili SEO ve AI Hazırlık Puanı</p>
                <p style="font-size:40px;font-weight:800;line-height:1.1">{{ $audit['score'] }} <span style="font-size:18px;color:#64748b">/ {{ $audit['measurable'] }} ölçülebilen puan</span></p>
                <p style="font-size:12px;color:#64748b;max-width:640px">Toplam 100 puandan {{ 100 - $audit['measurable'] }} puan, bağlı olmayan servisler yüzünden ölçülemiyor ve puana katılmıyor. Bu puan sitenin teknik hazırlığını gösterir; Google, OpenAI veya başka bir firmanın resmî puanı değildir.</p>
            </div>
            <div style="text-align:right">
                <p style="font-size:12px;color:#64748b">Son hesaplama: {{ $report['checked_at'] }}</p>
                <x-filament::button wire:click="recalculate" wire:loading.attr="disabled" icon="heroicon-o-arrow-path">Yeniden hesapla</x-filament::button>
            </div>
        </div>
    </x-filament::section>

    <x-filament::section heading="Puanın ayrıntısı" description="Her satır hangi testten kaç puan geldiğini gösterir.">
        <div style="overflow-x:auto">
            <table class="w-full text-sm" style="min-width:640px">
                <thead><tr style="text-align:left"><th style="padding:6px">Test</th><th style="padding:6px">Durum</th><th style="padding:6px">Ayrıntı</th><th style="padding:6px;text-align:right">Puan</th></tr></thead>
                <tbody>
                @foreach($audit['categories'] as $category)
                    <tr style="background:rgba(100,116,139,.08)"><td colspan="3" style="padding:8px 6px;font-weight:700">{{ $category['label'] }}</td><td style="padding:8px 6px;text-align:right;font-weight:700">{{ round($category['earned'], 1) }} / {{ $category['weight'] }}</td></tr>
                    @foreach($category['checks'] as $check)
                        <tr style="border-top:1px solid rgba(100,116,139,.15)">
                            <td style="padding:6px">{{ $check['label'] }}</td>
                            <td style="padding:6px;color:{{ $statusColor[$check['status']] }};font-weight:600">{{ $statusText[$check['status']] }}</td>
                            <td style="padding:6px;color:#64748b">{{ $check['detail'] }}</td>
                            <td style="padding:6px;text-align:right">{{ $check['status'] === 'no_data' ? '—' : round($check['points'], 1).' / '.round($check['max'], 1) }}</td>
                        </tr>
                    @endforeach
                @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <x-filament::section heading="Yapay zekâ görünürlüğü" description="ChatGPT, Gemini, Copilot, Perplexity ve Claude cevaplarında ZİYADE EMLAK'ın geçme oranı.">
        <p style="color:#64748b">Ölçüm bekleniyor. Bu ölçüm ücretli yapay zekâ API'leri gerektirir ve varsayılan olarak kapalıdır. Açılırsa her testte sorgu, model, tarih, dil ve bölge kaydedilir. Sonuçlar modele, zamana ve konuma göre değişir; API cevabı, tüketici uygulamasındaki sıralamanın aynısı değildir.</p>
    </x-filament::section>

    <x-filament::section heading="Bot erişimi (robots.txt)" description="Cloudflare ve sunucu güvenlik duvarı buradan ölçülemez; bu tablo yalnızca robots.txt kurallarını gösterir. Eğitim botlarının izni kendiliğinden değiştirilmez.">
        <div style="overflow-x:auto">
            <table class="w-full text-sm" style="min-width:560px">
                <thead><tr style="text-align:left"><th style="padding:6px">Bot</th><th style="padding:6px">Tür</th><th style="padding:6px">Ne için</th><th style="padding:6px">İlanlara erişim</th><th style="padding:6px">Yönetim paneli</th></tr></thead>
                <tbody>
                @foreach($report['bots'] as $bot)
                    <tr style="border-top:1px solid rgba(100,116,139,.15)">
                        <td style="padding:6px;font-family:monospace">{{ $bot['bot'] }}</td>
                        <td style="padding:6px">{{ $bot['kind'] }}</td>
                        <td style="padding:6px;color:#64748b">{{ $bot['purpose'] }}</td>
                        <td style="padding:6px;color:{{ $bot['allowed'] ? '#059669' : '#dc2626' }}">{{ $bot['allowed'] ? 'Açık' : 'Kapalı' }}</td>
                        <td style="padding:6px;color:{{ $bot['admin_blocked'] ? '#059669' : '#dc2626' }}">{{ $bot['admin_blocked'] ? 'Kapalı' : 'Açık' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p style="margin-top:8px;font-size:12px;color:#64748b"><a href="{{ route('seo.llms') }}" target="_blank" style="text-decoration:underline">/llms.txt</a> yayında. llms.txt zorunlu bir standart değildir; her yapay zekâ platformu okumayabilir.</p>
    </x-filament::section>

    <x-filament::section heading="İlan SEO eksikleri" description="Yayındaki ilanlardan eksiği olanlar (en yeni 25). İlanın kendisi değiştirilmez.">
        @forelse($report['listings'] as $row)
            <div style="padding:6px 0;border-top:1px solid rgba(100,116,139,.15)">
                <a href="{{ $row['url'] }}" target="_blank" style="font-weight:600">#{{ $row['id'] }} {{ $row['title'] }}</a>
                <span style="color:#d97706;font-size:12px"> — {{ implode(', ', $row['issues']) }}</span>
            </div>
        @empty
            <p style="color:#059669">Eksiği olan yayında ilan bulunmadı.</p>
        @endforelse
    </x-filament::section>

    <x-filament::section heading="Arama motoru ve analitik bağlantıları" description="Hiçbiri henüz bağlı değil. Bağlamak için hesap yetkisi ve onayınız gerekir; ücretli olanlar kapalı kalır.">
        @foreach($this->integrations() as $integration)
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;padding:6px 0;border-top:1px solid rgba(100,116,139,.15)">
                <span><strong>{{ $integration['name'] }}</strong> <span style="color:#64748b">— {{ $integration['gives'] }}</span></span>
                <span style="color:#64748b">Bağlı değil · {{ $integration['cost'] }}</span>
            </div>
        @endforeach
    </x-filament::section>
</x-filament-panels::page>
