import { router, usePage } from '@inertiajs/react';
import { Phone, Printer } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { useLiveReload } from '@/hooks/use-live-reload';
import { StaffShell } from '@/components/staff/staff-shell';
import type { StaffToday } from '@/components/staff/staff-shell';
import { money } from '@/lib/menu';
import { autoPrint, printOrder, setAutoPrint } from '@/lib/print';
import type { PrintKind } from '@/lib/print';
import { cn } from '@/lib/utils';
import {
    accept,
    complete,
    ready,
    reject,
    undo,
    cancel as cancelOrder,
    rider as assignRider,
} from '@/routes/staff/orders';

type Card = {
    number: string;
    fulfilment: 'delivery' | 'pickup';
    customer: string;
    phone: string;
    scheduledFor: string | null;
    placedAt: string | null;
    preparingAt: string | null;
    readyAt: string | null;
    outAt: string | null;
    prepMinutes: number;
    suggestedPrep: number;
    items: { line: string; mods: string }[];
    allergy: string | null;
    note: string | null;
    address: string | null;
    total: number;
    paid: boolean;
    payment: string;
    rider: { name: string; phone: string | null } | null;
};

type Rider = {
    id: number;
    name: string;
    phone: string | null;
    out: string | null;
};

type Props = {
    serverNow: string;
    columns: { new: Card[]; preparing: Card[]; ready: Card[]; out: Card[] };
    riders: Rider[];
    prepChoices: number[];
    rejectReasons: string[];
    /** How long Undo shows after Accept. */
    undoSeconds: number;
    today: StaffToday;
    canAssignRiders: boolean;
};

const COLUMNS: { key: keyof Props['columns']; label: string; dot: string }[] = [
    { key: 'new', label: 'New', dot: 'bg-ember-flame' },
    { key: 'preparing', label: 'Preparing', dot: 'bg-ember-success' },
    { key: 'ready', label: 'Ready', dot: 'bg-[#7A4B06]' },
    { key: 'out', label: 'Out for delivery', dot: 'bg-ember-text' },
];

const telHref = (phone: string) => `tel:${phone.replace(/[^\d+]/g, '')}`;

export default function OrdersBoard({
    serverNow,
    columns,
    riders,
    prepChoices,
    rejectReasons,
    undoSeconds,
    today,
    canAssignRiders,
}: Props) {
    useLiveReload('orders', ['serverNow', 'columns', 'riders', 'today'], {
        fallbackMs: 10000,
    });

    const now = useNow(serverNow);
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [busy, setBusy] = useState<string | null>(null);

    const post = (
        url: string,
        number: string,
        data: Record<string, string | number> = {},
        onSuccess?: () => void,
    ) => {
        setBusy(number);
        router.post(url, data, {
            preserveScroll: true,
            preserveState: true,
            onSuccess,
            onFinish: () => setBusy(null),
        });
    };
    const [printOn, setPrintOn] = useState<PrintKind | 'off'>('off');

    useEffect(() => setPrintOn(autoPrint()), []);

    return (
        <>
            <StaffShell current="orders" title="Orders" today={today}>
                {errors.board && (
                    <p
                        role="alert"
                        className="shrink-0 bg-ember-danger px-6 py-2.5 text-sm font-bold text-white"
                    >
                        {errors.board}
                    </p>
                )}

                <div
                    role="group"
                    aria-label="Riders"
                    className="flex shrink-0 flex-wrap items-center gap-2.5 px-[18px] pt-3.5"
                >
                    <label className="order-last ml-auto flex items-center gap-2 text-[13px] font-bold">
                        Print on accept
                        <select
                            value={printOn}
                            onChange={(e) => {
                                const kind = e.target.value as
                                    | PrintKind
                                    | 'off';
                                setPrintOn(kind);
                                setAutoPrint(kind);
                            }}
                            className="h-9 rounded-full border-[1.5px] border-[#DCCFBD] bg-white px-3 text-[13px]"
                        >
                            <option value="off">Off</option>
                            <option value="ticket">Kitchen ticket</option>
                            <option value="receipt">Receipt</option>
                            <option value="both">Both</option>
                        </select>
                    </label>
                    <span className="text-sm font-bold">Riders</span>
                    {riders.length === 0 ? (
                        <span className="text-sm text-ember-text">
                            No riders on shift. Switch them on in Menu &amp;
                            slots.
                        </span>
                    ) : (
                        riders.map((r) => (
                            <span
                                key={r.id}
                                className="inline-flex items-center gap-2 rounded-full border border-ember-line bg-white py-1 pr-1 pl-3 text-sm font-bold"
                            >
                                {r.name}
                                <span
                                    className={cn(
                                        'rounded-full px-2.5 py-1 text-xs whitespace-nowrap',
                                        r.out
                                            ? 'bg-[#FBE3D6] text-[#8F3212]'
                                            : 'bg-[#E3F0D8] text-ember-success',
                                    )}
                                >
                                    {r.out ? `On delivery ${r.out}` : 'Free'}
                                </span>
                            </span>
                        ))
                    )}
                </div>

                <div className="grid min-h-0 flex-1 grid-cols-1 gap-3.5 overflow-y-auto p-[18px] pt-3.5 md:grid-cols-2 xl:grid-cols-4 xl:overflow-hidden">
                    {COLUMNS.map((col) => {
                        const cards = columns[col.key];

                        return (
                            <section
                                key={col.key}
                                aria-label={`${col.label} orders`}
                                className="flex min-h-0 flex-col rounded-[18px] bg-ember-sand"
                            >
                                <h2 className="flex items-center gap-2 px-4 py-3.5 text-base font-bold">
                                    <span
                                        className={cn(
                                            'size-2.5 rounded-full',
                                            col.dot,
                                        )}
                                    />
                                    {col.label}
                                    <span className="ml-auto flex h-[26px] min-w-[26px] items-center justify-center rounded-full bg-white text-[13px]">
                                        {cards.length}
                                    </span>
                                </h2>
                                <div className="flex min-h-0 flex-1 [scrollbar-width:thin] [scrollbar-color:#CDBFAB_transparent] flex-col gap-2.5 overflow-y-auto px-2.5 pb-3">
                                    {cards.length === 0 && (
                                        <p className="mx-1.5 my-2 rounded-[14px] border-[1.5px] border-dashed border-[#CDBFAB] p-[18px] text-center text-sm text-ember-text">
                                            Nothing here right now
                                        </p>
                                    )}
                                    {cards.map((card) => (
                                        <OrderCard
                                            key={card.number}
                                            card={card}
                                            column={col.key}
                                            now={now}
                                            busy={busy === card.number}
                                            riders={riders}
                                            canAssign={canAssignRiders}
                                            prepChoices={prepChoices}
                                            rejectReasons={rejectReasons}
                                            undoMs={undoSeconds * 1000}
                                            onAccept={(m) =>
                                                post(
                                                    accept.url(card.number),
                                                    card.number,
                                                    { prep_minutes: m },
                                                    () =>
                                                        printOn !== 'off' &&
                                                        printOrder(
                                                            card.number,
                                                            printOn,
                                                        ),
                                                )
                                            }
                                            onReject={(reason) =>
                                                post(
                                                    reject.url(card.number),
                                                    card.number,
                                                    { reason },
                                                )
                                            }
                                            onUndo={() =>
                                                post(
                                                    undo.url(card.number),
                                                    card.number,
                                                )
                                            }
                                            onCancel={(reason) =>
                                                post(
                                                    cancelOrder.url(
                                                        card.number,
                                                    ),
                                                    card.number,
                                                    { reason },
                                                )
                                            }
                                            onReady={() =>
                                                post(
                                                    ready.url(card.number),
                                                    card.number,
                                                )
                                            }
                                            onAssign={(id) =>
                                                post(
                                                    assignRider.url(
                                                        card.number,
                                                    ),
                                                    card.number,
                                                    { rider_id: id },
                                                )
                                            }
                                            onComplete={() =>
                                                post(
                                                    complete.url(card.number),
                                                    card.number,
                                                )
                                            }
                                        />
                                    ))}
                                </div>
                            </section>
                        );
                    })}
                </div>
            </StaffShell>
        </>
    );
}

type CardProps = {
    canAssign: boolean;
    card: Card;
    column: keyof Props['columns'];
    now: number;
    busy: boolean;
    riders: Rider[];
    prepChoices: number[];
    rejectReasons: string[];
    undoMs: number;
    onAccept: (minutes: number) => void;
    onReject: (reason: string) => void;
    onUndo: () => void;
    onCancel: (reason: string) => void;
    onReady: () => void;
    onAssign: (riderId: number) => void;
    onComplete: () => void;
};

function OrderCard({
    canAssign,
    card,
    column,
    now,
    busy,
    riders,
    prepChoices,
    rejectReasons,
    undoMs,
    onAccept,
    onReject,
    onUndo,
    onCancel,
    onReady,
    onAssign,
    onComplete,
}: CardProps) {
    const [prep, setPrep] = useState(card.suggestedPrep);
    const [rejecting, setRejecting] = useState(false);
    const [picking, setPicking] = useState(false);
    const since = (iso: string | null) =>
        iso ? Math.max(0, now - Date.parse(iso)) : 0;
    const delivery = card.fulfilment === 'delivery';

    let timer: ReactNode = null;
    let border = 'border border-ember-line';
    let body: ReactNode = null;

    if (column === 'new') {
        const waiting = since(card.placedAt);
        const late = waiting > 120000;
        timer = (
            <Timer tone={late ? 'danger' : 'muted'}>
                {card.scheduledFor
                    ? `For ${card.scheduledFor}`
                    : `Waiting ${mmss(waiting)}`}
            </Timer>
        );
        border = cn(
            'border-2',
            late && !card.scheduledFor
                ? 'border-ember-danger'
                : 'border-ember-flame',
        );
        body = rejecting ? (
            <div
                role="group"
                aria-label="Reason for rejecting"
                className="flex flex-col gap-1.5 rounded-xl border-2 border-ember-danger p-2.5"
            >
                <span className="text-sm font-bold text-[#7A1F15]">
                    Why reject?{' '}
                    {card.paid
                        ? 'The customer gets a full refund.'
                        : 'The customer is told straight away.'}
                </span>
                {rejectReasons.map((r) => (
                    <Button
                        key={r}
                        kind="ghost"
                        disabled={busy}
                        onClick={() => onReject(r)}
                        className="text-left"
                    >
                        {r}
                    </Button>
                ))}
                <Button kind="dark" onClick={() => setRejecting(false)}>
                    Keep order
                </Button>
            </div>
        ) : (
            <>
                <div
                    role="group"
                    aria-label="Prep time"
                    className="flex gap-1.5"
                >
                    {prepChoices.map((m) => (
                        <button
                            key={m}
                            type="button"
                            aria-pressed={prep === m}
                            onClick={() => setPrep(m)}
                            className={cn(
                                'min-h-10 flex-1 cursor-pointer rounded-[10px] border-[1.5px] text-[13px] font-bold',
                                prep === m
                                    ? 'border-ember-charcoal bg-ember-charcoal text-ember-cream'
                                    : 'border-[#DCCFBD] bg-white',
                            )}
                        >
                            {m} min
                        </button>
                    ))}
                </div>
                <Button
                    kind="primary"
                    disabled={busy}
                    onClick={() => onAccept(prep)}
                >
                    {busy ? 'Accepting…' : `Accept · ready in ${prep} min`}
                </Button>
                <Button kind="danger" onClick={() => setRejecting(true)}>
                    Reject order
                </Button>
            </>
        );
    } else if (column === 'preparing') {
        const elapsed = since(card.preparingAt);
        const total = card.prepMinutes * 60000;
        const left = total - elapsed;
        const pct = Math.min(100, (elapsed / total) * 100);
        const due = card.preparingAt
            ? new Date(Date.parse(card.preparingAt) + total)
            : null;
        timer = (
            <Timer tone={left < 0 ? 'danger' : pct > 75 ? 'warn' : 'good'}>
                {left >= 0 ? `${mmss(left)} left` : `Late ${mmss(-left)}`}
            </Timer>
        );
        border = left < 0 ? 'border border-ember-danger' : border;
        body = (
            <>
                <div className="flex flex-col gap-1.5">
                    <div className="h-2 overflow-hidden rounded-full bg-ember-sand">
                        <div
                            className={cn(
                                'h-full rounded-full',
                                left < 0
                                    ? 'bg-ember-danger'
                                    : pct > 75
                                      ? 'bg-ember-gold'
                                      : 'bg-ember-success',
                            )}
                            style={{ width: `${pct}%` }}
                        />
                    </div>
                    {due && (
                        <span className="text-xs text-ember-caption">
                            Due{' '}
                            {due.toLocaleTimeString('en-US', {
                                hour: 'numeric',
                                minute: '2-digit',
                            })}
                        </span>
                    )}
                </div>
                {rejecting ? (
                    <div
                        role="group"
                        aria-label="Reason for cancelling"
                        className="flex flex-col gap-1.5 rounded-xl border-2 border-ember-danger p-2.5"
                    >
                        <span className="text-sm font-bold text-[#7A1F15]">
                            Why cancel?{' '}
                            {card.paid
                                ? 'The customer gets a full refund and an email.'
                                : 'The customer gets an email.'}
                        </span>
                        {rejectReasons.map((r) => (
                            <Button
                                key={r}
                                kind="ghost"
                                disabled={busy}
                                onClick={() => onCancel(r)}
                                className="text-left"
                            >
                                {r}
                            </Button>
                        ))}
                        <Button kind="dark" onClick={() => setRejecting(false)}>
                            Keep order
                        </Button>
                    </div>
                ) : (
                    <>
                        <Button kind="green" disabled={busy} onClick={onReady}>
                            Mark ready
                        </Button>
                        <div className="flex items-center justify-between gap-2">
                            {elapsed < undoMs ? (
                                <Button
                                    kind="ghost"
                                    disabled={busy}
                                    onClick={onUndo}
                                    className="min-h-8 rounded-full px-3 text-xs"
                                >
                                    Undo accept · {mmss(undoMs - elapsed)}
                                </Button>
                            ) : (
                                <span />
                            )}
                            <Button
                                kind="danger"
                                onClick={() => setRejecting(true)}
                                className="min-h-8 px-1 text-xs underline-offset-2 hover:underline"
                            >
                                Cancel order
                            </Button>
                        </div>
                    </>
                )}
            </>
        );
    } else if (column === 'ready') {
        const waiting = since(card.readyAt);
        timer = (
            <Timer tone={waiting > 600000 ? 'danger' : 'muted'}>
                Ready {mmss(waiting)}
            </Timer>
        );
        const free = riders.filter((r) => !r.out);
        body = !delivery ? (
            <Button kind="dark" disabled={busy} onClick={onComplete}>
                Picked up
            </Button>
        ) : picking ? (
            <div
                role="group"
                aria-label={`Choose a rider for ${card.number}`}
                className="flex flex-col gap-1.5 rounded-xl border-2 border-ember-charcoal p-2.5"
            >
                <span className="text-[13px] font-bold">Who’s taking it?</span>
                {riders.map((r) => (
                    <button
                        key={r.id}
                        type="button"
                        disabled={!!r.out || busy}
                        onClick={() => onAssign(r.id)}
                        className={cn(
                            'flex min-h-[46px] w-full items-center justify-between rounded-[10px] border-[1.5px] px-3 text-left text-[15px]',
                            r.out
                                ? 'cursor-not-allowed border-dashed border-[#DCCFBD] bg-[#F0E8DC] text-ember-caption'
                                : 'cursor-pointer border-ember-charcoal bg-white',
                        )}
                    >
                        <strong>{r.name}</strong>
                        <span className="text-xs font-medium">
                            {r.out ? `On delivery ${r.out}` : 'Free now'}
                        </span>
                    </button>
                ))}
                {riders.length > 0 && free.length === 0 && (
                    <span className="text-xs font-bold text-[#7A1F15]">
                        All riders are out. Keep the bag warm until one is back.
                    </span>
                )}
                {riders.length === 0 && (
                    <span className="text-xs font-bold text-[#7A1F15]">
                        No riders on shift. Switch them on in Menu &amp; slots.
                    </span>
                )}
                <Button kind="ghost" onClick={() => setPicking(false)}>
                    Cancel
                </Button>
            </div>
        ) : !canAssign ? (
            <span className="text-[13px] text-ember-text">
                Waiting for a rider to be assigned.
            </span>
        ) : (
            <Button kind="dark" onClick={() => setPicking(true)}>
                Assign rider
            </Button>
        );
    } else {
        timer = (
            <Timer tone="muted">{`${card.rider?.name ?? 'Rider'} · ${mmss(since(card.outAt))}`}</Timer>
        );
        body = (
            <>
                {card.address && (
                    <span className="text-[13px] text-ember-text">
                        {card.address}
                    </span>
                )}
                <span className="text-[13px] font-bold">
                    Rider: {card.rider?.name ?? 'not set'}
                    {card.outAt &&
                        ` · left ${new Date(card.outAt).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })}`}
                </span>
                <div className="flex gap-2">
                    {card.rider?.phone && (
                        <a
                            href={telHref(card.rider.phone)}
                            className="flex min-h-12 flex-1 items-center justify-center rounded-xl border-[1.5px] border-[#DCCFBD] text-sm font-bold"
                        >
                            Call {card.rider.name}
                        </a>
                    )}
                    <Button
                        kind="green"
                        disabled={busy}
                        onClick={onComplete}
                        className="flex-1"
                    >
                        Delivered
                    </Button>
                </div>
            </>
        );
    }

    return (
        <article
            className={cn(
                'flex flex-col gap-2.5 rounded-2xl bg-white p-3.5',
                border,
            )}
        >
            <div className="flex items-start justify-between gap-2">
                <div className="flex flex-col gap-1.5">
                    <span className="text-[17px] font-bold">{card.number}</span>
                    <span
                        className={cn(
                            'self-start rounded-full px-2.5 py-1 text-xs font-bold',
                            delivery
                                ? 'bg-[#FBE3D6] text-[#8F3212]'
                                : 'bg-[#FBEBD0] text-[#7A4B06]',
                        )}
                    >
                        {delivery ? 'Delivery' : 'Pickup'}
                    </span>
                </div>
                <span className="flex flex-col items-end gap-1.5">
                    {timer}
                    <PrintMenu number={card.number} />
                </span>
            </div>
            <div className="flex items-center justify-between gap-2">
                <span className="text-sm font-medium">{card.customer}</span>
                <a
                    href={telHref(card.phone)}
                    aria-label={`Call ${card.customer}`}
                    className="flex size-9 items-center justify-center rounded-full border border-[#DCCFBD]"
                >
                    <Phone className="size-4" aria-hidden="true" />
                </a>
            </div>
            <ul className="flex flex-col gap-1.5">
                {card.items.map((item, i) => (
                    <li key={i} className="flex flex-col gap-px">
                        <span className="text-[15px] font-bold">
                            {item.line}
                        </span>
                        {item.mods && (
                            <span className="text-[13px] text-ember-text">
                                {item.mods}
                            </span>
                        )}
                    </li>
                ))}
            </ul>
            {card.allergy && (
                <span className="rounded-[10px] bg-ember-danger px-2.5 py-2 text-[13px] font-bold text-white">
                    Allergy: {card.allergy}
                </span>
            )}
            {card.note && (
                <span className="rounded-[10px] bg-[#FBEBD0] px-2.5 py-2 text-[13px] text-[#4A3A1E]">
                    Note: {card.note}
                </span>
            )}
            <span className="text-xs text-ember-caption">
                {money(card.total)} · {card.payment}
                {card.paid ? ' · Paid' : ''}
            </span>
            {body}
        </article>
    );
}

function Timer({
    tone,
    children,
}: {
    tone: 'danger' | 'warn' | 'good' | 'muted';
    children: ReactNode;
}) {
    const colour = {
        danger: 'text-ember-danger',
        warn: 'text-[#7A4B06]',
        good: 'text-ember-success',
        muted: 'text-ember-text',
    }[tone];

    return (
        <span
            className={cn(
                'text-[13px] font-bold whitespace-nowrap tabular-nums',
                colour,
            )}
        >
            {children}
        </span>
    );
}

/** Small "Print" that offers the receipt, the kitchen ticket or both. */
function PrintMenu({ number }: { number: string }) {
    const [open, setOpen] = useState(false);
    const pick = (kind: PrintKind) => {
        setOpen(false);
        printOrder(number, kind);
    };

    return (
        <span className="relative">
            <button
                type="button"
                aria-expanded={open}
                aria-label={`Print ${number}`}
                onClick={() => setOpen(!open)}
                className="flex h-7 cursor-pointer items-center gap-1 rounded-full border border-[#DCCFBD] px-2.5 text-xs font-bold"
            >
                <Printer className="size-3.5" aria-hidden="true" />
                Print
            </button>
            {open && (
                <span
                    role="menu"
                    className="absolute top-8 right-0 z-10 flex w-40 flex-col rounded-xl border border-ember-line bg-white p-1 shadow-lg"
                >
                    {(
                        [
                            ['receipt', 'Receipt'],
                            ['ticket', 'Kitchen ticket'],
                            ['both', 'Both'],
                        ] as const
                    ).map(([kind, label]) => (
                        <button
                            key={kind}
                            type="button"
                            role="menuitem"
                            onClick={() => pick(kind)}
                            className="min-h-9 cursor-pointer rounded-lg px-3 text-left text-[13px] font-bold hover:bg-ember-cream"
                        >
                            {label}
                        </button>
                    ))}
                </span>
            )}
        </span>
    );
}

function Button({
    kind,
    className,
    children,
    ...props
}: {
    kind: 'primary' | 'dark' | 'green' | 'ghost' | 'danger';
    className?: string;
    children: ReactNode;
} & Omit<React.ComponentProps<'button'>, 'className'>) {
    const styles = {
        primary: 'bg-ember-flame text-ember-charcoal',
        dark: 'bg-ember-charcoal text-ember-cream',
        green: 'bg-ember-success text-white',
        ghost: 'border-[1.5px] border-[#DCCFBD] bg-white',
        danger: 'bg-transparent text-[#8F3212]',
    }[kind];

    return (
        <button
            type="button"
            {...props}
            className={cn(
                'min-h-12 cursor-pointer rounded-xl px-4 text-[15px] font-bold disabled:opacity-60',
                styles,
                className,
            )}
        >
            {children}
        </button>
    );
}

function mmss(ms: number): string {
    const total = Math.floor(ms / 1000);

    return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`;
}

/** Ticks every second, corrected for any difference between this device's clock and the server's. */
function useNow(serverNow: string): number {
    const [offset] = useState(() => Date.parse(serverNow) - Date.now());
    const [now, setNow] = useState(() => Date.now() + offset);

    useEffect(() => {
        const id = window.setInterval(() => setNow(Date.now() + offset), 1000);

        return () => window.clearInterval(id);
    }, [offset]);

    return now;
}
