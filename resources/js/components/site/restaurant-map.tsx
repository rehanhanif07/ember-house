import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';

export type MapPin = {
    lat: number;
    lng: number;
    /** Map picture address, with {z}/{x}/{y}. */
    tiles: string;
    /** The map's credit line (HTML). It must stay visible. */
    credit: string;
    /** New addresses must be pinned (address forms only). */
    pinRequired?: boolean;
    /** Addresses are suggested while typing (Geoapify is set up). */
    suggest?: boolean;
};

const PIN = `<div class="eh-map-pin"><span>Ember House</span><i></i></div>`;

/**
 * A live OpenStreetMap map with the restaurant's pin. Leaflet loads only on pages that
 * show a map. Until it's ready, or if it fails, `fallback` shows instead.
 */
export function RestaurantMap({
    pin,
    label,
    fallback,
}: {
    pin: MapPin;
    label: string;
    fallback: ReactNode;
}) {
    const box = useRef<HTMLDivElement>(null);
    const [ready, setReady] = useState(false);

    useEffect(() => {
        let map: import('leaflet').Map | null = null;
        let gone = false;

        Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')])
            .then(([{ default: L }]) => {
                if (gone || !box.current) {
                    return;
                }

                const touch = window.matchMedia('(pointer: coarse)').matches;
                map = L.map(box.current, {
                    center: [pin.lat, pin.lng],
                    zoom: 16,
                    // The page scrolls past the map: zoom with the buttons or two fingers.
                    scrollWheelZoom: false,
                    dragging: !touch,
                    attributionControl: false,
                });
                L.control.attribution({ prefix: false }).addTo(map);
                L.tileLayer(pin.tiles, {
                    maxZoom: 19,
                    attribution: pin.credit,
                }).addTo(map);
                L.marker([pin.lat, pin.lng], {
                    icon: L.divIcon({
                        html: PIN,
                        className: '',
                        iconSize: [0, 0],
                    }),
                    keyboard: false,
                    title: 'Ember House',
                }).addTo(map);
                setReady(true);
            })
            .catch(() => setReady(false));

        return () => {
            gone = true;
            map?.remove();
        };
    }, [pin.lat, pin.lng, pin.tiles, pin.credit]);

    return (
        <div className="relative aspect-[800/440] w-full overflow-hidden bg-[#EFE6D6]">
            {!ready && <div className="absolute inset-0">{fallback}</div>}
            <div
                ref={box}
                role="region"
                aria-label={label}
                className="absolute inset-0 z-0"
            />
        </div>
    );
}
