(() => {
    'use strict';
    const calendar = document.querySelector('.gift-calendar');
    const data = document.querySelector('[data-gift-calendar]');
    if (!calendar || !data) return;
    const bundle = JSON.parse(data.textContent);
    calendar.addEventListener('toggle', () => {
        calendar.querySelector('[data-calendar-state]').textContent = calendar.open ? 'Kapat ▴' : 'Aç ▾';
    });
    const formatter = new Intl.DateTimeFormat('tr-TR', {month: 'long', timeZone: 'Europe/Istanbul'});
    const yearSelect = calendar.querySelector('[data-calendar-year]');
    yearSelect.addEventListener('change', () => {
        const fragment = document.createDocumentFragment();
        let month, list;
        for (const event of bundle.events.filter(event => event.date.startsWith(yearSelect.value)).sort((a, b) => a.date.localeCompare(b.date))) {
            const nextMonth = event.date.slice(5, 7);
            if (nextMonth !== month) {
                month = nextMonth;
                const heading = document.createElement('h3');
                heading.textContent = formatter.format(new Date(event.date + 'T12:00:00+03:00'));
                list = document.createElement('ul');
                fragment.append(heading, list);
            }
            const item = document.createElement('li');
            const time = document.createElement('time');
            time.dateTime = event.date;
            time.textContent = event.date.slice(8, 10);
            item.append(time, document.createTextNode(' ' + event.title));
            list.append(item);
        }
        if (!bundle.religious_years.includes(Number(yearSelect.value))) {
            const warning = document.createElement('p');
            warning.textContent = 'Bu yılın dinî takvimi henüz doğrulanmadı; tarihler tahmin edilmez.';
            fragment.append(warning);
        }
        calendar.querySelector('[data-calendar-events]').replaceChildren(fragment);
    });
})();
