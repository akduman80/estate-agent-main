{{-- Sadece yönetici görür: ilanı Sosyal Medya uygulamasıyla bağlı tüm hesaplarda + WhatsApp Durum'da paylaşır --}}
<section class="listing-hub" data-listing-hub data-share-url="{{ route('listings.social-hub.share', $listing->slug) }}" data-status-url="{{ url('/sosyal-medya-paylasim') }}" aria-label="Tüm platformlarda paylaş">
    <button type="button" class="listing-hub__button" data-hub-go>Tüm platformlarda paylaş</button>
    <p class="listing-hub__note">Instagram, Facebook, TikTok, LinkedIn, Threads, Telegram, X ve WhatsApp Durum. Bu düğmeyi sadece yönetici görür.</p>
    <ul class="listing-hub__results" data-hub-results aria-live="polite"></ul>
</section>
@once
    @push('head')
        <style>
            .listing-hub{margin-top:12px;border:1px solid #fed7aa;background:#fff7ed;border-radius:16px;padding:16px}
            .listing-hub__button{display:block;width:100%;min-height:48px;border:0;border-radius:999px;background:linear-gradient(90deg,#ff7a18,#ff3d6e);color:#fff;font-weight:800;font-size:16px;cursor:pointer}
            .listing-hub__button:disabled{opacity:.6;cursor:wait}
            .listing-hub__button:focus-visible{outline:3px solid #0f2a4a;outline-offset:2px}
            .listing-hub__note{margin:8px 0 0;font-size:12px;color:#9a3412}
            .listing-hub__results{list-style:none;margin:10px 0 0;padding:0;display:grid;gap:6px;font-size:14px}
            .listing-hub__results li{display:flex;justify-content:space-between;gap:8px;background:#fff;border-radius:10px;padding:8px 10px}
            .listing-hub__results li.ok{background:#ecfdf5;color:#065f46}.listing-hub__results li.err{background:#fef2f2;color:#991b1b}
            .listing-hub__results a{font-weight:700;color:inherit}
        </style>
    @endpush
    @push('scripts')
        <script>
        (() => {
            const box = document.querySelector('[data-listing-hub]');
            if (!box) return;
            const btn = box.querySelector('[data-hub-go]');
            const list = box.querySelector('[data-hub-results]');
            const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const row = (name, text, cls, link) => {
                const li = document.createElement('li');
                if (cls) li.className = cls;
                const a = document.createElement('span'); a.textContent = name;
                const b = document.createElement('span'); b.textContent = text;
                if (link) { const l = document.createElement('a'); l.href = link; l.target = '_blank'; l.rel = 'noopener'; l.textContent = ' Gör'; b.append(l); }
                li.append(a, b); list.append(li); return li;
            };
            btn.addEventListener('click', async () => {
                if (!confirm('Bu ilan bağlı tüm sosyal medya hesaplarında paylaşılsın mı?')) return;
                btn.disabled = true; btn.textContent = 'Paylaşılıyor…'; list.innerHTML = '';
                try {
                    const send = (tekrar) => fetch(box.dataset.shareUrl + (tekrar ? '?tekrar=1' : ''), { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' }, credentials: 'same-origin' });
                    let r = await send(false);
                    let d = await r.json().catch(() => ({}));
                    if (r.status === 409 && d.tekrar_sor) {
                        if (!confirm(d.message + ' Aynı paylaşım tekrar yapılsın mı?')) { btn.disabled = false; btn.textContent = 'Tüm platformlarda paylaş'; return; }
                        r = await send(true); d = await r.json().catch(() => ({}));
                    }
                    if (!r.ok) throw new Error(d.message || 'Paylaşım başlatılamadı.');
                    if (d.whatsapp) row('WhatsApp Durum', d.whatsapp.message, d.whatsapp.ok ? 'ok' : 'err');
                    if (d.hub_error) row('Sosyal medya', d.hub_error, 'err');
                    (d.hub?.atlanan || []).forEach((h) => row(h.platform_ad || h.platform, 'Atlandı: ' + h.neden));
                    const rows = {};
                    (d.hub?.hesaplar || []).forEach((h) => { rows[h.id] = row(h.platform_ad + ' · ' + h.ad, 'Paylaşılıyor…'); });
                    let ok = d.whatsapp?.ok ? 1 : 0;
                    if (d.hub?.id) {
                        for (let i = 0; i < 60; i++) {
                            await new Promise((res) => setTimeout(res, 4000));
                            const s = await fetch(box.dataset.statusUrl + '/' + d.hub.id, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' }).then((x) => x.json()).catch(() => null);
                            if (!s || !s.sonuclar) continue;
                            s.sonuclar.forEach((x) => {
                                const li = rows[x.hesap_id] || Object.values(rows).find((r) => !r.dataset.done && r.firstChild.textContent.startsWith(x.platform_ad)); if (!li || li.dataset.done) return;
                                if (x.basarili) ok++;
                                li.dataset.done = '1'; li.className = x.basarili ? 'ok' : 'err';
                                const span = li.lastChild; span.textContent = x.basarili ? '✓ ' + (x.mesaj || 'Paylaşıldı') : '✗ ' + x.mesaj;
                                if (x.link) { const l = document.createElement('a'); l.href = x.link; l.target = '_blank'; l.rel = 'noopener'; l.textContent = ' Gör'; span.append(l); }
                            });
                            if (s.bitti) break;
                        }
                    }
                    btn.textContent = ok ? 'Paylaşıldı ✓' : 'Paylaşılamadı, tekrar dene';
                } catch (e) {
                    row('Hata', e.message, 'err');
                    btn.textContent = 'Tüm platformlarda paylaş';
                } finally {
                    btn.disabled = false;
                }
            });
        })();
        </script>
    @endpush
@endonce
