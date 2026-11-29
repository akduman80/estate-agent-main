<div wire:ignore x-data="{
    api: null, error: '', syncing: false,
    async init() {
        try {
            const css = url => { if (!document.querySelector(`link[href=&quot;${url}&quot;]`)) { const node = document.createElement('link'); node.rel = 'stylesheet'; node.href = url; document.head.append(node); } };
            css(@js(asset('vendor/leaflet/leaflet.css')));
            css(@js(asset('zyd-map/projects-explorer.css').'?v='.filemtime(public_path('zyd-map/projects-explorer.css'))));
            const script = url => new Promise((resolve, reject) => { const node = document.createElement('script'); node.src = url; node.onload = resolve; node.onerror = reject; document.head.append(node); });
            window.zydListingExplorerAssets ??= (async () => {
                if (!window.L) await script(@js(asset('vendor/leaflet/leaflet.js')));
                if (!window.ZydProjectsExplorer) await script(@js(asset('zyd-map/projects-explorer.js').'?v='.filemtime(public_path('zyd-map/projects-explorer.js'))));
            })().catch(error => { window.zydListingExplorerAssets = null; throw error; });
            await window.zydListingExplorerAssets;
            if (!this.$el.isConnected) return;
            const current = key => this.$wire.get('data.form_details.' + key) ?? this.$wire.get('data.' + key);
            this.api = window.ZydProjectsExplorer(this.$el.querySelector('.project-explorer'), {
                initial: { latitude: current('latitude'), longitude: current('longitude') },
                onPick: (lat, lng) => {
                    this.syncing = true;
                    for (const [key, value] of [['latitude', lat], ['longitude', lng]]) {
                        const coordinate = Number(value.toFixed(7));
                        this.$wire.set('data.form_details.' + key, coordinate, false);
                        this.$wire.set('data.' + key, coordinate, false);
                    }
                    this.$nextTick(() => { this.syncing = false; });
                },
            });
            this.$watch('$wire.data.form_details', () => {
                if (this.syncing) return;
                const lat = this.$wire.get('data.form_details.latitude');
                const lng = this.$wire.get('data.form_details.longitude');
                this.api?.setLocation(lat, lng);
                for (const [key, value] of [['latitude', lat], ['longitude', lng]]) {
                    if (value === null || value === undefined || value === '') this.$wire.set('data.' + key, null, false);
                    else if (Number.isFinite(Number(value))) this.$wire.set('data.' + key, Number(value), false);
                }
            });
        } catch { this.error = 'Harita yüklenemedi. Sayfayı yenileyin veya enlem ve boylam alanlarını kullanın. Form verileriniz korunur.'; }
    },
    destroy() { this.api?.destroy(); this.api = null; },
}">
    @include('partials.projects-map-explorer', ['mapPicker' => true, 'mapProjects' => $mapProjects ?? \App\Services\SharedMapRecords::records()])
    <p class="mt-2 text-sm">Haritadan, adresten veya ada/parsel aramasından konum seçin. Koordinatlar ilan formuna aktarılır. Konumun seçtiğiniz il ve ilçeyle eşleştiğini kontrol edin.</p>
    <p x-text="error" role="alert" class="mt-2 text-sm text-danger-600"></p>
</div>
