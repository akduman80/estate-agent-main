(() => {
    'use strict';
    const dialog = document.getElementById('parcel-legal-notice');
    if (!dialog || !document.getElementById('project-map')) return;
    const key = 'zydemlak.parcelLegalNotice.v1';
    const open = () => { if (!dialog.open) dialog.showModal(); };
    document.querySelector('[data-parcel-legal-open]').addEventListener('click', open);
    dialog.querySelector('[data-parcel-legal-accept]').addEventListener('click', () => {
        try { window.localStorage.setItem(key, 'accepted'); } catch (_) { /* Show again next visit if storage is unavailable. */ }
        dialog.close();
    });
    let accepted = false;
    try { accepted = window.localStorage.getItem(key) === 'accepted'; } catch (_) { /* Keep the notice visible if storage is unavailable. */ }
    if (!accepted) open();
})();
