import { Printer } from 'lucide-react';
import { router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { useLiveReload } from '@/hooks/use-live-reload';
import { StaffShell } from '@/components/staff/staff-shell';
import type { StaffToday } from '@/components/staff/staff-shell';
import { printOrder } from '@/lib/print';
import { cn } from '@/lib/utils';
import { bump, start } from '@/routes/staff/kitchen';

type Item = { qty: number; name: string; mods: string[]; note: string | null };

type Ticket = {
    number: string;
    type: 'Delivery' | 'Pickup';
    customer: string;
    prepMinutes: number;
    items: Item[];
    allergy: string | null;
};

type Props = {
    serverNow: string;
    tickets: (Ticket & { since: string | null })[];
    upNext: (Ticket & { due: string; waitingSince: string | null })[];
    today: StaffToday;
    canManageOrders: boolean;
};

const STRUCK_KEY = 'ember-house.kitchen.struck';

export default function Kitchen({
    serverNow,
    tickets,
    upNext,
    today,
    canManageOrders,
}: Props) {
    useLiveReload('orders', ['serverNow', 'tickets', 'upNext', 'today'], {
        fallbackMs: 10000,
    });

    const now = useNow(serverNow);
    const [struck, setStruck] = useStruck(tickets.map((t) => t.number));
    const [busy, setBusy] = useState<string | null>(null);

    const allDay = useMemo(() => {
        const counts = new Map<string, number>();

        for (const t of tickets) {
            t.items.forEach((item, i) => {
                if (!struck[t.number]?.includes(i)) {
                    counts.set(
                        item.name,
                        (counts.get(item.name) ?? 0) + item.qty,
                    );
                }
            });
        }

        return [...counts.entries()].sort((a, b) => b[1] - a[1]);
    }, [tickets, struck]);

    const act = (url: string, number: string) => {
        setBusy(number);
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => setBusy(null),
            },
        );
    };

    const toggle = (number: string, index: number) =>
        setStruck((s) => {
            const list = s[number] ?? [];

            return {
                ...s,
                [number]: list.includes(index)
                    ? list.filter((i) => i !== index)
                    : [...list, index],
            };
        });

    return (
        <>
            <StaffShell
                canManageOrders={canManageOrders}
                current="kitchen"
                title="Kitchen"
                today={today}
            >
                <div className="flex min-h-0 flex-1 gap-4 bg-[#141210] p-[18px]">
                    <div className="grid min-w-0 flex-1 [scrollbar-width:thin] [scrollbar-color:#3A352F_transparent] auto-rows-max content-start gap-3.5 overflow-y-auto md:grid-cols-2 xl:grid-cols-3">
                        {tickets.length === 0 && (
                            <p className="col-span-full rounded-[18px] border-2 border-dashed border-[#3A352F] p-10 text-center text-lg text-[#CFC4B4]">
                                All caught up. Start an order from “Up next” and
                                its ticket appears here.
                            </p>
                        )}
                        {tickets.map((t) => {
                            const elapsed = t.since
                                ? Math.max(0, now - Date.parse(t.since))
                                : 0;
                            const limit = t.prepMinutes * 60000;
                            const colour =
                                elapsed > limit
                                    ? 'bg-ember-danger'
                                    : elapsed > limit * 0.75
                                      ? 'bg-[#B97A10]'
                                      : 'bg-ember-success';

                            return (
                                <article
                                    key={t.number}
                                    aria-label={`Ticket ${t.number}`}
                                    className="flex flex-col overflow-hidden rounded-2xl bg-[#24211D] text-ember-cream"
                                >
                                    <div
                                        className={cn(
                                            'flex items-center justify-between gap-2 px-3.5 py-3 text-white',
                                            colour,
                                        )}
                                    >
                                        <span className="flex flex-col">
                                            <span className="text-lg font-bold">
                                                {t.number}
                                            </span>
                                            <span className="text-[13px] font-medium">
                                                {t.type} · {t.customer}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    printOrder(
                                                        t.number,
                                                        'ticket',
                                                    )
                                                }
                                                className="mt-1 flex h-7 cursor-pointer items-center gap-1 self-start rounded-full bg-white/15 px-2.5 text-xs font-bold"
                                            >
                                                <Printer
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                Print ticket
                                            </button>
                                        </span>
                                        <span
                                            className="font-display text-[26px] font-semibold tabular-nums"
                                            aria-label={`Cooking for ${Math.floor(elapsed / 60000)} minutes`}
                                        >
                                            {mmss(elapsed)}
                                        </span>
                                    </div>
                                    {t.allergy && (
                                        <span className="bg-ember-danger px-3.5 py-2.5 text-[15px] font-bold text-white">
                                            ALLERGY: {t.allergy}
                                        </span>
                                    )}
                                    {t.items.map((item, i) => {
                                        const done =
                                            struck[t.number]?.includes(i) ??
                                            false;

                                        return (
                                            <button
                                                key={i}
                                                type="button"
                                                aria-pressed={done}
                                                onClick={() =>
                                                    toggle(t.number, i)
                                                }
                                                className={cn(
                                                    'flex w-full cursor-pointer items-start gap-2.5 border-t border-[#3A352F] px-3.5 py-2.5 text-left',
                                                    done &&
                                                        'line-through opacity-40',
                                                )}
                                            >
                                                <span className="min-w-8 text-xl font-bold text-ember-gold">
                                                    {item.qty}×
                                                </span>
                                                <span className="flex flex-col gap-0.5">
                                                    <span className="text-lg font-bold">
                                                        {item.name}
                                                    </span>
                                                    {item.mods.map((m) => (
                                                        <span
                                                            key={m}
                                                            className={cn(
                                                                'text-[13px] font-bold tracking-[0.3px] uppercase',
                                                                /^no\b/i.test(m)
                                                                    ? 'text-[#FF8A70]'
                                                                    : 'text-ember-gold',
                                                            )}
                                                        >
                                                            {m}
                                                        </span>
                                                    ))}
                                                    {item.note &&
                                                        item.note !==
                                                            t.allergy && (
                                                            <span className="text-[13px] text-ember-gold">
                                                                Note:{' '}
                                                                {item.note}
                                                            </span>
                                                        )}
                                                </span>
                                            </button>
                                        );
                                    })}
                                    <button
                                        type="button"
                                        disabled={busy === t.number}
                                        onClick={() =>
                                            act(bump.url(t.number), t.number)
                                        }
                                        className="m-3 mt-auto min-h-14 cursor-pointer rounded-xl bg-ember-success text-[17px] font-bold text-white disabled:opacity-60"
                                    >
                                        {busy === t.number
                                            ? 'Bumping…'
                                            : 'Bump · ready'}
                                    </button>
                                </article>
                            );
                        })}
                    </div>

                    <aside className="flex w-[260px] shrink-0 [scrollbar-width:thin] flex-col gap-4 overflow-y-auto">
                        <section
                            aria-label="Up next"
                            className="flex flex-col gap-2.5 rounded-2xl bg-[#24211D] p-4 text-ember-cream"
                        >
                            <h2 className="text-base font-bold text-ember-gold">
                                Up next{' '}
                                {upNext.length > 0 && `· ${upNext.length}`}
                            </h2>
                            {upNext.length === 0 ? (
                                <span className="text-[13px] text-[#CFC4B4]">
                                    No new orders waiting.
                                </span>
                            ) : (
                                upNext.map((o) => (
                                    <div
                                        key={o.number}
                                        className="flex flex-col gap-2 border-t border-[#3A352F] pt-2.5"
                                    >
                                        <div className="flex items-baseline justify-between gap-2">
                                            <span className="font-bold">
                                                {o.number}
                                            </span>
                                            <span className="text-xs font-bold text-ember-gold">
                                                {o.due}
                                            </span>
                                        </div>
                                        <span className="text-[13px] text-[#CFC4B4]">
                                            {o.type} ·{' '}
                                            {o.items
                                                .map(
                                                    (i) =>
                                                        `${i.qty}× ${i.name}`,
                                                )
                                                .join(', ')}
                                        </span>
                                        {o.allergy && (
                                            <span className="rounded-md bg-ember-danger px-2 py-1 text-xs font-bold text-white">
                                                ALLERGY: {o.allergy}
                                            </span>
                                        )}
                                        <button
                                            type="button"
                                            disabled={busy === o.number}
                                            onClick={() =>
                                                act(
                                                    start.url(o.number),
                                                    o.number,
                                                )
                                            }
                                            className="min-h-11 cursor-pointer rounded-xl bg-ember-flame text-sm font-bold text-ember-charcoal disabled:opacity-60"
                                        >
                                            {busy === o.number
                                                ? 'Starting…'
                                                : 'Start cooking'}
                                        </button>
                                    </div>
                                ))
                            )}
                        </section>

                        <section
                            aria-label="All-day counts"
                            className="flex flex-col gap-2.5 rounded-2xl bg-[#24211D] p-4 text-ember-cream"
                        >
                            <h2 className="text-base font-bold text-ember-gold">
                                All day
                            </h2>
                            <span className="text-[13px] text-[#CFC4B4]">
                                Items still to cook across open tickets. Tap an
                                item on a ticket when it’s done.
                            </span>
                            {allDay.length > 0 && (
                                <ul className="flex flex-col">
                                    {allDay.map(([name, qty]) => (
                                        <li
                                            key={name}
                                            className="flex justify-between gap-2.5 border-b border-[#3A352F] py-2.5 text-[15px]"
                                        >
                                            <span>{name}</span>
                                            <strong className="text-lg text-ember-gold">
                                                {qty}
                                            </strong>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </aside>
                </div>
            </StaffShell>
        </>
    );
}

function mmss(ms: number): string {
    const total = Math.floor(ms / 1000);

    return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
}

/** Ticks every second, corrected for any difference between this tablet's clock and the server's. */
function useNow(serverNow: string): number {
    const [offset] = useState(() => Date.parse(serverNow) - Date.now());
    const [now, setNow] = useState(() => Date.now() + offset);

    useEffect(() => {
        const id = window.setInterval(() => setNow(Date.now() + offset), 1000);

        return () => window.clearInterval(id);
    }, [offset]);

    return now;
}

/** Struck-through items are per screen: they're remembered on this tablet, and forgotten once the ticket is bumped. */
function useStruck(
    open: string[],
): [
    Record<string, number[]>,
    (fn: (s: Record<string, number[]>) => Record<string, number[]>) => void,
] {
    const [struck, setStruck] = useState<Record<string, number[]>>({});

    useEffect(() => {
        try {
            setStruck(
                JSON.parse(window.localStorage.getItem(STRUCK_KEY) ?? '{}'),
            );
        } catch {
            setStruck({});
        }
    }, []);

    const openKey = open.join(',');

    useEffect(() => {
        setStruck((s) =>
            Object.fromEntries(
                Object.entries(s).filter(([n]) => open.includes(n)),
            ),
        );
        // Only when the set of open tickets changes.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [openKey]);

    useEffect(() => {
        window.localStorage.setItem(STRUCK_KEY, JSON.stringify(struck));
    }, [struck]);

    return [struck, setStruck];
}
