import { Crosshair, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { MapPin } from '@/components/site/restaurant-map';
import { reverse } from '@/routes/geo';

export type Spot = { lat: number; lng: number };
export type FoundAddress = {
    line1: string | null;
    city: string | null;
    postcode: string | null;
};

type Status =
    | { kind: 'idle' }
    | { kind: 'locating' }
    | { kind: 'reading' }
    | { kind: 'filled' }
    | { kind: 'blank' }
    | { kind: 'error'; message: string };

const DROP_PIN = '<div class="eh-drop-pin"><i></i></div>';

/**
 * A map for a new address: "Use my current location", or tap / drag the pin. The street,
 * city and ZIP are then filled in from the pin for the customer to check.
 */
export function LocationPicker({
    map,
    value,
    onPick,
    onClear,
    error,
}: {
    map: MapPin;
    /** The server's "drop a pin" message, when it's missing. */
    error?: string;
    value: Spot | null;
    onPick: (spot: Spot, found: FoundAddress | null) => void;
    onClear: () => void;
}) {
    const box = useRef<HTMLDivElement>(null);
    const leaflet = useRef<{
        map: import('leaflet').Map;
        marker: import('leaflet').Marker | null;
        L: typeof import('leaflet');
    } | null>(null);
    const pickRef = useRef(onPick);
    const [status, setStatus] = useState<Status>({ kind: 'idle' });

    useEffect(() => {
        pickRef.current = onPick;
    }, [onPick]);

    /** Puts the pin there and fills in the address from it. */
    /** Puts the pin there. With lookup, also fills in the address from it. */
    const place = async (spot: Spot, move = false, lookup = true) => {
        const l = leaflet.current;

        if (l) {
            if (l.marker) {
                l.marker.setLatLng([spot.lat, spot.lng]);
            } else {
                l.marker = l.L.marker([spot.lat, spot.lng], {
                    draggable: true,
                    autoPan: true,
                    icon: l.L.divIcon({
                        html: DROP_PIN,
                        className: '',
                        iconSize: [0, 0],
                    }),
                    title: 'Your delivery spot. Drag to adjust.',
                }).addTo(l.map);
                l.marker.on('dragend', () => {
                    const at = l.marker!.getLatLng();
                    void place({ lat: at.lat, lng: at.lng });
                });
            }

            if (move) {
                l.map.setView([spot.lat, spot.lng], 17);
            }
        }

        if (!lookup) {
            return;
        }

        setStatus({ kind: 'reading' });

        try {
            const response = await fetch(
                reverse.url({
                    query: {
                        lat: spot.lat.toFixed(6),
                        lng: spot.lng.toFixed(6),
                    },
                }),
                {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                },
            );
            const found = response.ok
                ? ((await response.json()) as FoundAddress)
                : null;
            const useful = found && (found.line1 || found.city);
            pickRef.current(spot, useful ? found : null);
            setStatus({ kind: useful ? 'filled' : 'blank' });
        } catch {
            pickRef.current(spot, null);
            setStatus({ kind: 'blank' });
        }
    };

    useEffect(() => {
        let gone = false;

        Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')])
            .then(([{ default: L }]) => {
                if (gone || !box.current) {
                    return;
                }

                const start = value ?? { lat: map.lat, lng: map.lng };
                const m = L.map(box.current, {
                    center: [start.lat, start.lng],
                    zoom: value ? 17 : 14,
                    scrollWheelZoom: false,
                    attributionControl: false,
                });
                L.control.attribution({ prefix: false }).addTo(m);
                L.tileLayer(map.tiles, {
                    maxZoom: 19,
                    attribution: map.credit,
                }).addTo(m);
                leaflet.current = { map: m, marker: null, L };

                if (value) {
                    void place(value, false, false);
                }

                m.on(
                    'click',
                    (e) => void place({ lat: e.latlng.lat, lng: e.latlng.lng }),
                );
            })
            .catch(() =>
                setStatus({
                    kind: 'error',
                    message: 'The map didn’t load. Type your address below.',
                }),
            );

        return () => {
            gone = true;
            leaflet.current?.map.remove();
            leaflet.current = null;
        };
        // The map is made once; the pin moves inside it.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [map.lat, map.lng, map.tiles, map.credit]);

    // A pin set from outside (an address picked from the suggestions) moves the marker.
    useEffect(() => {
        const l = leaflet.current;

        if (!value || !l) {
            return;
        }

        const at = l.marker?.getLatLng();

        if (
            at &&
            Math.abs(at.lat - value.lat) < 1e-7 &&
            Math.abs(at.lng - value.lng) < 1e-7
        ) {
            return;
        }

        void place(value, true, false);
        setStatus({ kind: 'idle' });
        // place is stable enough here: it only reads refs.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [value?.lat, value?.lng]);

    const locate = () => {
        if (!window.isSecureContext || !('geolocation' in navigator)) {
            setStatus({
                kind: 'error',
                message:
                    'Your browser only shares your location on a secure page. Tap the map instead.',
            });

            return;
        }

        setStatus({ kind: 'locating' });
        navigator.geolocation.getCurrentPosition(
            (p) =>
                void place(
                    { lat: p.coords.latitude, lng: p.coords.longitude },
                    true,
                ),
            (e) =>
                setStatus({
                    kind: 'error',
                    message:
                        e.code === e.PERMISSION_DENIED
                            ? 'Location is turned off for this site. Tap the map instead.'
                            : 'We couldn’t find your location. Tap the map instead.',
                }),
            { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 },
        );
    };

    const clear = () => {
        const l = leaflet.current;
        l?.marker?.remove();

        if (l) {
            l.marker = null;
        }

        setStatus({ kind: 'idle' });
        onClear();
    };

    const message = {
        idle: value
            ? 'Your pin is set. Drag it to adjust.'
            : map.pinRequired
              ? 'Tap the map where we should deliver, or use your current location, so the rider finds the right door.'
              : 'Optional: tap the map where we should deliver, so the rider finds the right door.',
        locating: 'Finding you…',
        reading: 'Reading the address at your pin…',
        filled: 'We filled in the address from your pin. Check it, and add your apartment or floor.',
        blank: 'Pin saved. We couldn’t read the street there, so please type it below.',
        error: status.kind === 'error' ? status.message : '',
    }[status.kind];

    return (
        <div className="flex flex-col gap-2.5 sm:col-span-6">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="text-sm font-medium">
                    {map.pinRequired ? (
                        'Confirm your location'
                    ) : (
                        <>
                            Pin your location{' '}
                            <span className="text-ember-caption">
                                (optional)
                            </span>
                        </>
                    )}
                </span>
                <span className="flex gap-2">
                    {value && (
                        <button
                            type="button"
                            onClick={clear}
                            className="flex h-9 cursor-pointer items-center gap-1 rounded-full px-3 text-[13px] font-bold text-ember-text"
                        >
                            <X className="size-3.5" aria-hidden="true" />
                            Remove pin
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={locate}
                        disabled={status.kind === 'locating'}
                        className="flex h-9 cursor-pointer items-center gap-1.5 rounded-full bg-ember-charcoal px-3.5 text-[13px] font-bold text-ember-cream disabled:opacity-60"
                    >
                        <Crosshair className="size-4" aria-hidden="true" />
                        Use my current location
                    </button>
                </span>
            </div>
            <div
                ref={box}
                role="application"
                aria-label="Map. Tap where we should deliver."
                className={`relative z-0 h-[220px] overflow-hidden rounded-[16px] border-[1.5px] bg-[#EFE6D6] ${error && !value ? 'border-ember-danger' : 'border-[#D9CCB9]'}`}
            />
            {error && !value && (
                <span
                    role="alert"
                    className="text-[13px] font-bold text-ember-danger"
                >
                    {error}
                </span>
            )}
            <p
                role="status"
                className={
                    status.kind === 'error'
                        ? 'text-[13px] font-bold text-ember-danger'
                        : status.kind === 'filled'
                          ? 'text-[13px] font-bold text-ember-success'
                          : 'text-[13px] text-ember-caption'
                }
            >
                {message}
            </p>
        </div>
    );
}
