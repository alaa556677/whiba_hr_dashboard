@php
    $base = $getContainer()->getStatePath();
@endphp
<div
    wire:ignore
    x-data="{
        lat: $wire.entangle('{{ $base }}.latitude'),
        lng: $wire.entangle('{{ $base }}.longitude'),
        radius: $wire.entangle('{{ $base }}.radius_meters'),
        map: null, marker: null, circle: null,
        loadLeaflet() {
            if (window.L) { return Promise.resolve(); }
            if (! window.whibaLeaflet) {
                const css = document.createElement('link');
                css.rel = 'stylesheet';
                css.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
                document.head.appendChild(css);
                window.whibaLeaflet = new Promise((resolve) => {
                    const script = document.createElement('script');
                    script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
                    script.onload = resolve;
                    document.head.appendChild(script);
                });
            }
            return window.whibaLeaflet;
        },
        init() {
            this.loadLeaflet().then(() => {
                const start = [parseFloat(this.lat) || 30.0444, parseFloat(this.lng) || 31.2357];
                this.map = L.map(this.$refs.map).setView(start, 17);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(this.map);
                this.marker = L.marker(start, { draggable: true }).addTo(this.map);
                this.circle = L.circle(start, { radius: parseInt(this.radius) || 15, color: '#435629' }).addTo(this.map);
                const place = (latlng) => {
                    this.marker.setLatLng(latlng);
                    this.circle.setLatLng(latlng);
                    this.lat = latlng.lat.toFixed(7);
                    this.lng = latlng.lng.toFixed(7);
                };
                this.map.on('click', (e) => place(e.latlng));
                this.marker.on('dragend', () => place(this.marker.getLatLng()));
                this.$watch('radius', (value) => this.circle.setRadius(parseInt(value) || 15));
                this.$watch('lat', () => this.sync());
                this.$watch('lng', () => this.sync());
                setTimeout(() => this.map.invalidateSize(), 300);
            });
        },
        sync() {
            const lat = parseFloat(this.lat), lng = parseFloat(this.lng);
            if (! this.map || isNaN(lat) || isNaN(lng)) { return; }
            this.marker.setLatLng([lat, lng]);
            this.circle.setLatLng([lat, lng]);
        },
    }"
>
    <div x-ref="map" style="height: 22rem; border-radius: 1rem; border: 1px solid #E1E7D8; z-index: 0;"></div>
    <p class="mt-2 text-sm text-gray-500">{{ __('Click the map or drag the pin to set the site location. The circle shows the allowed radius.') }}</p>
</div>
