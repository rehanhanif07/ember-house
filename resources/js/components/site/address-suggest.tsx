import { useEffect, useId, useRef, useState } from 'react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';
import { suggest } from '@/routes/geo';

export type Suggestion = {
    label: string;
    line1: string | null;
    city: string | null;
    postcode: string | null;
    lat: number;
    lng: number;
};

/**
 * The street field, with addresses suggested as people type (after 3 letters and a short
 * pause). Picking one fills in the address and the pin. Without suggestions it's a plain field.
 */
export function AddressSuggest({
    enabled,
    value,
    onChange,
    onPick,
    invalid,
    className,
    ...props
}: {
    enabled: boolean;
    value: string;
    onChange: (value: string) => void;
    onPick: (suggestion: Suggestion) => void;
    invalid?: boolean;
    className?: string;
} & Omit<ComponentProps<'input'>, 'value' | 'onChange' | 'className'>) {
    const listId = useId();
    const [items, setItems] = useState<Suggestion[]>([]);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(-1);
    // Only what the customer typed is searched, not what a pick filled in.
    const typed = useRef(false);

    useEffect(() => {
        const text = value.trim();

        if (!enabled || !typed.current || text.length < 3) {
            setItems([]);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(suggest.url({ query: { q: text } }), {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            })
                .then((r) => (r.ok ? (r.json() as Promise<Suggestion[]>) : []))
                .then((found) => {
                    setItems(found);
                    setActive(-1);
                    setOpen(found.length > 0);
                })
                .catch(() => undefined);
        }, 350);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [value, enabled]);

    const pick = (s: Suggestion) => {
        typed.current = false;
        setOpen(false);
        setItems([]);
        onPick(s);
    };

    const showing = open && items.length > 0;

    return (
        <div className="relative w-full min-w-0">
            <input
                {...props}
                role={enabled ? 'combobox' : undefined}
                aria-autocomplete={enabled ? 'list' : undefined}
                aria-expanded={enabled ? showing : undefined}
                aria-controls={enabled ? listId : undefined}
                aria-activedescendant={
                    showing && active >= 0 ? `${listId}-${active}` : undefined
                }
                aria-invalid={invalid}
                value={value}
                onChange={(e) => {
                    typed.current = true;
                    onChange(e.target.value);
                }}
                onKeyDown={(e) => {
                    if (!showing) {
                        return;
                    }

                    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                        e.preventDefault();
                        setActive((i) =>
                            e.key === 'ArrowDown'
                                ? Math.min(items.length - 1, i + 1)
                                : Math.max(0, i - 1),
                        );
                    } else if (e.key === 'Enter' && active >= 0) {
                        e.preventDefault();
                        pick(items[active]);
                    } else if (e.key === 'Escape') {
                        setOpen(false);
                    }
                }}
                onBlur={() => window.setTimeout(() => setOpen(false), 150)}
                onFocus={() => items.length > 0 && setOpen(true)}
                className={className}
            />
            {showing && (
                <ul
                    id={listId}
                    role="listbox"
                    aria-label="Suggested addresses"
                    className="absolute top-full right-0 left-0 z-30 mt-1.5 flex flex-col overflow-hidden rounded-[14px] border border-ember-line bg-white py-1 shadow-[0_18px_40px_-16px_rgba(28,26,23,0.35)]"
                >
                    {items.map((s, i) => (
                        <li
                            key={`${s.lat},${s.lng},${i}`}
                            id={`${listId}-${i}`}
                            role="option"
                            aria-selected={i === active}
                            // mousedown, so the pick happens before the field loses focus.
                            onMouseDown={(e) => {
                                e.preventDefault();
                                pick(s);
                            }}
                            onMouseEnter={() => setActive(i)}
                            className={cn(
                                'cursor-pointer px-3.5 py-2.5 text-left text-sm',
                                i === active
                                    ? 'bg-ember-cream'
                                    : 'bg-white',
                            )}
                        >
                            {s.label}
                        </li>
                    ))}
                    <li
                        aria-hidden="true"
                        className="px-3.5 pt-1 pb-1.5 text-right text-[11px] text-ember-caption"
                    >
                        Powered by Geoapify · © OpenStreetMap
                    </li>
                </ul>
            )}
        </div>
    );
}
