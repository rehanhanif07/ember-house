import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

/**
 * Admin → Hours & delivery: the restaurant's pin (drag it, or click the map) and a ring for
 * each delivery band. Rings are drawn at band ÷ road factor: how far each band reaches in a
 * straight line. Reads and writes the Livewire page's \`ops\`.
 */

type Band = { upto: string | number; fee: string | number };
type Ops = {
    lat: string | number | null;
    lng: string | number | null;
    unit: 'mi' | 'km';
    road_factor: string | number;
    bands: Band[];
};
type Wire = {
    get: (name: string) => unknown;
    set: (name: string, value: unknown) => void;
    $watch?: (name: string, callback: () => void) => void;
};
type Config = { tiles: string; credit: string; sign: string };

const SHADES = ['#E85D2A', '#F2B441', '#B8431A', '#7A4B06', '#2F5214', '#5C5348', '#A3261B', '#1C1A17'];
const PIN = `<div style="position:absolute;transform:translate(-50%,-100%);cursor:grab"><i style="display:block;width:30px;height:30px;border:4px solid #fff;border-radius:50% 50% 50% 0;background:#E85D2A;box-shadow:0 0 0 6px rgba(232,93,42,.25);transform:rotate(-45deg)"></i></div>`;

const num = (v: unknown): number | null => {
    const n = typeof v === 'number' ? v : parseFloat(String(v ?? ''));

    return Number.isFinite(n) ? n : null;
};

function deliveryMap(root: HTMLElement, wire: Wire): void {
    const box = root.querySelector<HTMLElement>('[data-map]');

    if (!box || box.dataset.ready) {
        return;
    }

    box.dataset.ready = '1';
    const config = JSON.parse(root.dataset.config ?? '{}') as Config;
    const ops = () => wire.get('ops') as Ops;
    const first = ops();
    const lat = num(first.lat);
    const lng = num(first.lng);

    // No pin yet: the whole country, to find the restaurant.
    const map = L.map(box, { scrollWheelZoom: false, attributionControl: false }).setView(
        lat !== null && lng !== null ? [lat, lng] : [54.5, -2.5],
        lat !== null && lng !== null ? 13 : 5,
    );
    L.control.attribution({ prefix: false }).addTo(map);
    L.tileLayer(config.tiles, { maxZoom: 19, attribution: config.credit }).addTo(map);

    let marker: L.Marker | null = null;
    let rings: L.Circle[] = [];
    let lastOuter = 0;

    const setPin = (at: L.LatLng) => {
        wire.set('ops.lat', at.lat.toFixed(6));
        wire.set('ops.lng', at.lng.toFixed(6));
    };

    let drawn = '';

    const draw = () => {
        const o = ops();
        // Only when something that changes the map changed.
        const key = JSON.stringify([o.lat, o.lng, o.unit, o.road_factor, o.bands]);

        if (key === drawn) {
            return;
        }

        drawn = key;
        const pLat = num(o.lat);
        const pLng = num(o.lng);
        rings.forEach((r) => r.remove());
        rings = [];

        if (pLat === null || pLng === null) {
            marker?.remove();
            marker = null;

            return;
        }

        if (marker) {
            marker.setLatLng([pLat, pLng]);
        } else {
            marker = L.marker([pLat, pLng], {
                draggable: true,
                title: 'The restaurant. Drag to move.',
                icon: L.divIcon({ html: PIN, className: '', iconSize: [0, 0] }),
            }).addTo(map);
            marker.on('dragend', () => setPin(marker!.getLatLng()));
        }

        const factor = Math.min(2, Math.max(1, num(o.road_factor) ?? 1.3));
        const metres = o.unit === 'km' ? 1000 : 1609.344;
        const bands = (o.bands ?? [])
            .map((b) => ({ upto: num(b.upto), fee: num(b.fee) }))
            .filter((b): b is { upto: number; fee: number | null } => b.upto !== null && b.upto > 0)
            .sort((a, b) => b.upto - a.upto);

        // Largest first, so the smaller rings sit on top and stay clickable.
        bands.forEach((b, i) => {
            const shade = SHADES[(bands.length - 1 - i) % SHADES.length];
            rings.push(
                L.circle([pLat, pLng], {
                    radius: (b.upto * metres) / factor,
                    color: shade,
                    weight: 2,
                    fillColor: shade,
                    fillOpacity: 0.07,
                })
                    .bindTooltip(
                        `Up to ${b.upto} ${o.unit}${b.fee !== null ? ` · ${config.sign}${b.fee.toFixed(2)}` : ''}`,
                        { sticky: true },
                    )
                    .addTo(map),
            );
        });

        // Zoom to the whole area when its edge moves, not on every keystroke elsewhere.
        const outer = bands[0]?.upto ?? 0;

        if (rings[0] && outer !== lastOuter) {
            map.fitBounds(rings[0].getBounds(), { padding: [20, 20] });
        }

        lastOuter = outer;
    };

    map.on('click', (e: L.LeafletMouseEvent) => setPin(e.latlng));
    draw();
    wire.$watch?.('ops', () => queueMicrotask(draw));
    // Livewire updates (typing a band, "Find from our address") redraw too.
    document.addEventListener('livewire:update', () => queueMicrotask(draw));
    window.setInterval(() => box.isConnected && draw(), 1500);
}

/**
 * Admin → Restaurant details: click the map or drag the pin to place the restaurant. The page
 * fills in the address from the pin (`pinned`), and "Find this address on the map" moves it.
 */
type PlaceWire = Wire & { call: (method: string, ...args: unknown[]) => void };

function placePicker(root: HTMLElement, wire: PlaceWire): void {
    const box = root.querySelector<HTMLElement>('[data-map]');

    if (!box || box.dataset.ready) {
        return;
    }

    box.dataset.ready = '1';
    const config = JSON.parse(root.dataset.config ?? '{}') as Config;
    const read = () => ({ lat: num(wire.get('form.lat')), lng: num(wire.get('form.lng')) });
    const start = read();
    const has = start.lat !== null && start.lng !== null;
    const map = L.map(box, { scrollWheelZoom: false, attributionControl: false }).setView(
        has ? [start.lat!, start.lng!] : [54.5, -2.5],
        has ? 17 : 5,
    );
    L.control.attribution({ prefix: false }).addTo(map);
    L.tileLayer(config.tiles, { maxZoom: 19, attribution: config.credit }).addTo(map);

    let marker: L.Marker | null = null;
    let shown = '';

    const put = (lat: number, lng: number, zoom = false) => {
        if (marker) {
            marker.setLatLng([lat, lng]);
        } else {
            marker = L.marker([lat, lng], {
                draggable: true,
                title: 'The restaurant. Drag to move.',
                icon: L.divIcon({ html: PIN, className: '', iconSize: [0, 0] }),
            }).addTo(map);
            marker.on('dragend', () => {
                const at = marker!.getLatLng();
                shown = `${at.lat.toFixed(6)},${at.lng.toFixed(6)}`;
                wire.call('pinned', at.lat, at.lng);
            });
        }

        if (zoom) {
            map.setView([lat, lng], Math.max(map.getZoom(), 17));
        }
    };

    map.on('click', (e: L.LeafletMouseEvent) => {
        put(e.latlng.lat, e.latlng.lng);
        shown = `${e.latlng.lat.toFixed(6)},${e.latlng.lng.toFixed(6)}`;
        wire.call('pinned', e.latlng.lat, e.latlng.lng);
    });

    // "Find this address on the map" moves the pin from the server.
    const sync = () => {
        const { lat, lng } = read();

        if (lat === null || lng === null) {
            return;
        }

        const key = `${lat.toFixed(6)},${lng.toFixed(6)}`;

        if (key !== shown) {
            shown = key;
            put(lat, lng, true);
        }
    };

    sync();
    window.setInterval(() => box.isConnected && sync(), 800);
}

declare global {
    interface Window {
        emberDeliveryMap?: typeof deliveryMap;
        emberPlacePicker?: typeof placePicker;
    }
}

window.emberDeliveryMap = deliveryMap;
window.emberPlacePicker = placePicker;
window.dispatchEvent(new Event('ember-admin-map'));
