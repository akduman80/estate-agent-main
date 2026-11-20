(() => {
    'use strict';
    const dayNumber = value => Date.parse(value + 'T00:00:00Z') / 86400000;
    const todayInTurkey = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Istanbul', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
    const months = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
    const themes = new Set(['celebrate', 'love', 'family', 'profession', 'national', 'spiritual', 'respect']);
    const element = (tag, className, text) => { const el = document.createElement(tag); if (className) el.className = className; if (text) el.textContent = text; return el; };
    function initialize(root) {
        if (root.dataset.ready) return;
        root.dataset.ready = 'true';
        const data = JSON.parse(root.querySelector('[data-occasion-data]').textContent);
        const slides = root.querySelector('[data-slides]');
        const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)');
        let paused = reduceMotion.matches, index = 0, timer, frames = [], preview = data.preview_event || null, today = todayInTurkey();
        let visible = true;
        const pauseButton = root.querySelector('[data-pause]');
        const dateLabel = date => { const parts = date.split('-'); return `${Number(parts[2])} ${months[Number(parts[1]) - 1]} ${parts[0]}`; };
        function activeEvents() {
            if (data.mourning_start && data.mourning_end && today >= data.mourning_start && today <= data.mourning_end) return [{ title: 'Saygı ve rahmetle anıyoruz', copy: 'Kaybettiklerimizin hatırası önünde saygıyla eğiliyoruz.', theme: 'respect', respect: true, products: [] }];
            const active = data.events.filter(e => today >= e.start_date && today <= e.end_date && today <= e.last_date);
            const memorial = active.filter(e => e.respect && today >= e.date && today <= e.last_date);
            return memorial.length ? memorial : active.length ? active : data.perennials.filter(e => (!e.start || today >= e.start) && (!e.end || today <= e.end));
        }
        function buildFrames(events) {
            return events.flatMap(e => {
                const products = e.respect ? [] : (e.products || []).filter(id => data.products[id]);
                if (!products.length || e.media_url) return [{ event: e, products: [] }];
                const groups = [];
                for (let n = 0; n < products.length; n += 2) groups.push({ event: e, products: products.slice(n, n + 2) });
                return groups;
            });
        }
        function card(frame) {
            const e = frame.event, theme = themes.has(e.theme) ? e.theme : 'celebrate';
            const article = element('article', `go-slide go-theme-${theme}${e.respect ? ' go-respect' : ''}`);
            article.setAttribute('aria-roledescription', 'slayt');
            article.setAttribute('aria-label', e.title);
            if (e.media_url && /^https?:\/\/|^\//.test(e.media_url)) {
                const video = e.media_type === 'video';
                const media = element(video ? 'video' : 'img', 'go-media');
                media.src = e.media_url;
                if (video) { media.muted = true; media.loop = true; media.playsInline = true; media.preload = 'none'; media.setAttribute('muted', ''); media.setAttribute('aria-label', e.title + ' için sessiz video'); }
                else { media.alt = ''; media.decoding = 'async'; }
                media.addEventListener('error', () => media.classList.add('go-media-failed'));
                article.append(media);
            }
            const copy = element('div', 'go-copy');
            copy.append(element('p', 'go-eyebrow', e.respect ? 'SAYGIYLA · BİRLİKTE · DAİMA' : 'SİZE ÖZEL BİR HATIRA'));
            let badge = 'Yılın her günü sizinle';
            if (e.date) {
                const days = Math.max(0, Math.round(dayNumber(e.date) - dayNumber(today)));
                badge = days ? `${days} gün kaldı · ${dateLabel(e.date)}` : today <= e.last_date ? (e.date === e.last_date ? 'Bugün' : 'Bu özel günlerde birlikteyiz') : dateLabel(e.date);
                if (preview) badge = 'Tasarım önizlemesi · ' + dateLabel(e.date);
            }
            copy.append(element('span', 'go-countdown', badge), element('h3', '', e.title), element('p', '', e.copy));
            if (!e.respect) {
                const link = element('a', 'go-link', 'Mağazadaki ürünleri inceleyin');
                link.href = '#urunler';
                if (root.dataset.preview === 'true') link.removeAttribute('href');
                copy.append(link);
            }
            article.append(copy);
            if (frame.products.length) {
                const visual = element('div', 'go-visual');
                frame.products.forEach(id => {
                    const fig = element('figure', 'go-product'), img = element('img');
                    img.src = `/images/gift-occasions/products/${id}.webp`; img.alt = data.products[id] + ' · Mevcut mağaza baskı örneği'; img.width = 360; img.height = 360; img.decoding = 'async'; img.loading = 'lazy';
                    img.addEventListener('error', () => { img.hidden = true; });
                    fig.append(img, element('figcaption', '', data.products[id])); visual.append(fig);
                });
                article.append(visual);
            }
            return article;
        }
        function playCurrentMedia() {
            slides.querySelectorAll('video').forEach(v => {
                if (v.closest('.is-current') && !paused && visible && !document.hidden) { v.preload = 'metadata'; v.play().catch(() => {}); }
                else v.pause();
            });
        }
        function setTimer() {
            clearInterval(timer);
            if (!paused && visible && !document.hidden && frames.length > 1) timer = setInterval(() => show(index + 1), data.interval * 1000);
            playCurrentMedia();
        }
        function show(next) {
            index = (next + frames.length) % frames.length;
            [...slides.children].forEach((slide, n) => { const current = n === index; slide.classList.toggle('is-current', current); slide.hidden = !current; slide.setAttribute('aria-hidden', String(!current)); });
            root.querySelector('[data-position]').textContent = frames.length ? `${index + 1} / ${frames.length}` : '';
            playCurrentMedia();
        }
        function render() {
            frames = buildFrames(preview ? [preview] : activeEvents()); index = 0;
            slides.querySelectorAll('video').forEach(v => v.pause());
            slides.replaceChildren(...frames.map(card));
            if (!frames.length) slides.append(element('p', 'go-no-events', 'Yeni özel gün tasarımları hazırlanıyor.'));
            root.querySelector('[data-controls]').hidden = !frames.length;
            root.querySelector('[data-return]').hidden = !preview;
            root.querySelector('[data-status]').textContent = preview ? 'Tasarım önizlemesi. Otomatik yayın takvimi değişmedi.' : '';
            root.querySelector('[data-previous]').disabled = frames.length < 2;
            root.querySelector('[data-next]').disabled = frames.length < 2;
            show(0); setTimer();
        }
        function calendar() {
            const year = root.querySelector('[data-year]').value, container = root.querySelector('[data-months]');
            root.querySelector('[data-calendar-warning]').hidden = data.religious_years.map(String).includes(year);
            const groups = months.map(() => []);
            data.events.filter(e => e.date.startsWith(year + '-')).forEach(e => groups[Number(e.date.slice(5, 7)) - 1].push(e));
            container.replaceChildren(...groups.map((events, month) => {
                const details = element('details'); details.open = Number(today.slice(0, 4)) === Number(year) && Number(today.slice(5, 7)) === month + 1;
                const summary = element('summary', '', months[month]); summary.append(element('span', '', `${events.length} özel gün`)); details.append(summary);
                const list = element('ul');
                events.forEach(e => {
                    const li = element('li', e.last_date < today ? 'go-past' : e.date === today ? 'go-today' : '');
                    const button = element('button'); button.type = 'button'; const time = element('time', '', String(Number(e.date.slice(8)))); time.dateTime = e.date;
                    button.append(time, element('span', '', e.title));
                    button.setAttribute('aria-label', `${dateLabel(e.date)}, ${e.title}, tasarımını önizle`);
                    button.addEventListener('click', () => {
                        if (root.dataset.preview !== 'true' && !e.respect && activeEvents().some(current => current.respect && (!current.date || (today >= current.date && today <= current.last_date)))) {
                            root.querySelector('[data-status]').textContent = 'Bugün saygı ve anma görünümü uygulanıyor. Ürün reklamları bu görünümde gösterilmez.';
                            return;
                        }
                        preview = e; render(); root.querySelector('.go-stage').scrollIntoView({ behavior: reduceMotion.matches ? 'instant' : 'smooth', block: 'center' });
                    });
                    li.append(button); list.append(li);
                });
                if (!events.length) list.append(element('li', '', 'Bu ay için özel gün eklenmemiş.'));
                details.append(list); return details;
            }));
        }
        root.querySelector('[data-previous]').addEventListener('click', () => { show(index - 1); setTimer(); });
        root.querySelector('[data-next]').addEventListener('click', () => { show(index + 1); setTimer(); });
        const updatePause = () => { pauseButton.textContent = paused ? 'Hareketi başlat' : 'Hareketi durdur'; pauseButton.setAttribute('aria-pressed', String(paused)); root.classList.toggle('go-paused', paused); setTimer(); };
        pauseButton.addEventListener('click', () => { paused = !paused; updatePause(); });
        reduceMotion.addEventListener('change', () => { paused = reduceMotion.matches; updatePause(); });
        root.querySelector('[data-return]').addEventListener('click', () => { preview = null; render(); });
        root.querySelector('[data-year]').addEventListener('change', calendar);
        document.addEventListener('visibilitychange', setTimer);
        // Re-evaluate at midnight in Turkey, including pages left open overnight.
        setInterval(() => { const next = todayInTurkey(); if (next !== today) { today = next; preview = null; render(); calendar(); } }, 30000);
        if ('IntersectionObserver' in window) new IntersectionObserver(entries => { visible = entries[0].isIntersecting; setTimer(); }, { rootMargin: '100px' }).observe(root.querySelector('.go-stage'));
        render(); calendar(); updatePause();
    }
    document.querySelectorAll('[data-gift-occasions]').forEach(initialize);
})();
