@php
    $points = $points ?? [];
@endphp
<div
    wire:ignore
    x-data="{
        points: @js($points),
        init() {
            const boot = () => {
                const first = this.points[0];
                const map = L.map(this.$refs.map).setView([first.lat, first.lng], 17);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
                const bounds = [];
                this.points.forEach((p) => {
                    if (p.radius) { L.circle([p.lat, p.lng], { radius: p.radius, color: '#435629' }).addTo(map); }
                    L.circleMarker([p.lat, p.lng], { radius: 7, color: p.color, fillOpacity: .9 }).addTo(map).bindTooltip(p.label);
                    bounds.push([p.lat, p.lng]);
                });
                if (bounds.length > 1) { map.fitBounds(bounds, { padding: [30, 30], maxZoom: 18 }); }
                setTimeout(() => map.invalidateSize(), 300);
            };
            if (window.L) { return boot(); }
            const css = document.createElement('link');
            css.rel = 'stylesheet'; css.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
            document.head.appendChild(css);
            const script = document.createElement('script');
            script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
            script.onload = boot;
            document.head.appendChild(script);
        },
    }"
>
    @if (count($points))
        <div x-ref="map" style="height: 20rem; border-radius: 1rem; border: 1px solid #E1E7D8; z-index: 0;"></div>
    @endif
</div>
