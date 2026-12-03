import { router, usePage } from '@inertiajs/react';
import { Phone } from 'lucide-react';
import { useState } from 'react';
import { useLiveReload } from '@/hooks/use-live-reload';
import { StaffShell } from '@/components/staff/staff-shell';
import type { StaffToday } from '@/components/staff/staff-shell';
import { money } from '@/lib/menu';
import { cn } from '@/lib/utils';
import { start } from '@/routes/staff/kitchen';
import { booking as moveBooking } from '@/routes/staff/today';

type Scheduled = {
    number: string;
    time: string;
    customer: string;
    type: 'Delivery' | 'Pickup';
    large: boolean;
    items: string;
    total: number;
    cookAt: string;
    cookAtIso: string;
    started: boolean;
    statusLabel: string;
};

type Booking = {
    reference: string;
    time: string;
    startsAt: string;
    name: string;
    phone: string;
    partySize: number;
    seating: string;
    note: string | null;
    status: string;
    cardHeld: boolean;
};

type Props = {
    serverNow: string;
    today: StaffToday;
    scheduled: Scheduled[];
    bookings: Booking[];
    expected: { bookings: number; guests: number };
};

const STATUS: Record<
    string,
    { label: string; pill: string; next?: { status: string; label: string } }
> = {
    confirmed: {
        label: 'Booked',
        pill: 'bg-ember-sand text-ember-text',
        next: { status: 'arrived', label: 'Check in' },
    },
    arrived: {
        label: 'Arrived',
        pill: 'bg-[#FBEBD0] text-[#7A4B06]',
        next: { status: 'seated', label: 'Seat now' },
    },
    seated: {
        label: 'Seated',
        pill: 'bg-[#E3F0D8] text-ember-success',
        next: { status: 'completed', label: 'Finish' },
    },
    completed: { label: 'Finished', pill: 'bg-ember-sand text-ember-caption' },
    no_show: { label: 'No-show', pill: 'bg-[#FBE3D6] text-[#7A1F15]' },
};

const PILL = 'rounded-full px-2.5 py-1 text-xs font-bold whitespace-nowrap';
const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;

export default function Today({
    serverNow,
    today,
    scheduled,
    bookings,
    expected,
}: Props) {
    useLiveReload(
        'orders',
        ['serverNow', 'today', 'scheduled', 'bookings', 'expected'],
        // Bookings aren't announced, so this keeps checking for them.
        { fallbackMs: 15000, connectedMs: 15000 },
    );

    const { errors } = usePage().props as { errors: Record<string, string> };
    const now = Date.parse(serverNow);
    const [busy, setBusy] = useState<string | null>(null);

    const post = (
        url: string,
        key: string,
        data: Record<string, string> = {},
    ) => {
        setBusy(key);
        router.post(url, data, {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => setBusy(null),
        });
    };

    return (
        <>
            <StaffShell current="today" title="Today" today={today}>
                {errors.board && (
                    <p
                        role="alert"
                        className="shrink-0 bg-ember-danger px-6 py-2.5 text-sm font-bold text-white"
                    >
                        {errors.board}
                    </p>
                )}
                <div className="grid min-h-0 flex-1 gap-4 overflow-y-auto p-[18px] xl:grid-cols-2 xl:overflow-hidden">
                    <section
                        aria-labelledby="scheduled"
                        className="flex min-h-0 flex-col rounded-[18px] border border-ember-line bg-white"
                    >
                        <div className="flex flex-col gap-0.5 border-b border-ember-line px-[18px] py-4">
                            <h2
                                id="scheduled"
                                className="font-sans text-lg font-bold"
                            >
                                Scheduled orders
                            </h2>
                            <span className="text-[13px] text-ember-caption">
                                Pre-orders for today. Start cooking at the time
                                shown so they arrive on time.
                            </span>
                        </div>
                        <div className="flex min-h-0 flex-1 [scrollbar-width:thin] flex-col gap-2.5 p-3 xl:overflow-y-auto [&>*]:shrink-0">
                            {scheduled.length === 0 && (
                                <p className="p-4 text-center text-sm text-ember-text">
                                    No scheduled orders today.
                                </p>
                            )}
                            {scheduled.map((o) => {
                                const due =
                                    !o.started &&
                                    Date.parse(o.cookAtIso) <= now;

                                return (
                                    <article
                                        key={o.number}
                                        className={cn(
                                            'flex flex-wrap items-center gap-3.5 rounded-[14px] border p-3.5',
                                            due
                                                ? 'border-ember-flame bg-[#FFF4EC]'
                                                : 'border-ember-line',
                                        )}
                                    >
                                        <span className="w-[92px] shrink-0 font-display text-[22px] font-semibold whitespace-nowrap">
                                            {o.time}
                                        </span>
                                        <div className="flex min-w-[180px] flex-1 flex-col gap-1">
                                            <span className="flex flex-wrap items-center gap-2">
                                                <strong className="text-[15px]">
                                                    {o.customer}
                                                </strong>
                                                <span
                                                    className={cn(
                                                        PILL,
                                                        o.type === 'Delivery'
                                                            ? 'bg-[#FBE3D6] text-[#8F3212]'
                                                            : 'bg-[#FBEBD0] text-[#7A4B06]',
                                                    )}
                                                >
                                                    {o.type}
                                                </span>
                                                {o.large && (
                                                    <span
                                                        className={cn(
                                                            PILL,
                                                            'bg-ember-charcoal text-ember-gold',
                                                        )}
                                                    >
                                                        Large order
                                                    </span>
                                                )}
                                            </span>
                                            <span className="text-[13px] text-ember-text">
                                                {o.number} · {o.items} ·{' '}
                                                {money(o.total)}
                                            </span>
                                            {!o.started && (
                                                <span className="text-[13px] font-bold text-[#8F3212]">
                                                    {due
                                                        ? `Start now · was due ${o.cookAt}`
                                                        : `Start cooking ${o.cookAt}`}
                                                </span>
                                            )}
                                        </div>
                                        {o.started ? (
                                            <span
                                                className={cn(
                                                    PILL,
                                                    'bg-[#E3F0D8] text-ember-success',
                                                )}
                                            >
                                                {o.statusLabel}
                                            </span>
                                        ) : (
                                            <button
                                                type="button"
                                                disabled={busy === o.number}
                                                onClick={() =>
                                                    post(
                                                        start.url(o.number),
                                                        o.number,
                                                    )
                                                }
                                                className="min-h-12 shrink-0 cursor-pointer rounded-xl bg-ember-flame px-4 text-[15px] font-bold disabled:opacity-60"
                                            >
                                                Start cooking
                                            </button>
                                        )}
                                    </article>
                                );
                            })}
                        </div>
                    </section>

                    <section
                        aria-labelledby="bookings"
                        className="flex min-h-0 flex-col rounded-[18px] border border-ember-line bg-white"
                    >
                        <div className="flex items-end justify-between gap-2.5 border-b border-ember-line px-[18px] py-4">
                            <div className="flex flex-col gap-0.5">
                                <h2
                                    id="bookings"
                                    className="font-sans text-lg font-bold"
                                >
                                    Reservations
                                </h2>
                                <span className="text-[13px] text-ember-caption">
                                    {plural(expected.bookings, 'booking')} ·{' '}
                                    {plural(expected.guests, 'guest')} expected
                                </span>
                            </div>
                            <a
                                href="/admin/reservations"
                                className="text-sm font-bold text-ember-link"
                            >
                                Other days
                            </a>
                        </div>
                        <div className="min-h-0 flex-1 [scrollbar-width:thin] xl:overflow-y-auto">
                            {bookings.length === 0 && (
                                <p className="p-7 text-center text-sm text-ember-text">
                                    No bookings today.
                                </p>
                            )}
                            {bookings.map((b) => (
                                <BookingRow
                                    key={b.reference}
                                    booking={b}
                                    now={now}
                                    busy={busy === b.reference}
                                    onMove={(status) =>
                                        post(
                                            moveBooking.url(b.reference),
                                            b.reference,
                                            { status },
                                        )
                                    }
                                />
                            ))}
                        </div>
                    </section>
                </div>
            </StaffShell>
        </>
    );
}

function BookingRow({
    booking: b,
    now,
    busy,
    onMove,
}: {
    booking: Booking;
    now: number;
    busy: boolean;
    onMove: (status: string) => void;
}) {
    const [asking, setAsking] = useState(false);
    const look = STATUS[b.status] ?? {
        label: b.status,
        pill: 'bg-ember-sand text-ember-text',
    };
    const lateMinutes = Math.floor((now - Date.parse(b.startsAt)) / 60000);
    const late = b.status === 'confirmed' && lateMinutes >= 0;

    return (
        <div
            className={cn(
                'flex flex-wrap items-center gap-3.5 border-b border-[#F0E6D8] px-4 py-3.5',
                !look.next && 'opacity-60',
            )}
        >
            <span className="w-[86px] shrink-0 font-display text-xl font-semibold whitespace-nowrap">
                {b.time}
            </span>
            <div className="flex min-w-[170px] flex-1 flex-col gap-[3px]">
                <span className="flex flex-wrap items-center gap-2">
                    <strong className="text-[15px]">{b.name}</strong>
                    <span className="text-[13px] text-ember-text">
                        {plural(b.partySize, 'guest')} · {b.seating}
                    </span>
                </span>
                {b.note && (
                    <span className="text-[13px] text-ember-caption">
                        {b.note}
                    </span>
                )}
                {late && lateMinutes > 0 && (
                    <span className="text-[13px] font-bold text-ember-danger">
                        {lateMinutes} min late
                    </span>
                )}
            </div>
            <span className={cn(PILL, look.pill)}>{look.label}</span>
            <a
                href={`tel:${b.phone.replace(/[^\d+]/g, '')}`}
                aria-label={`Call ${b.name}`}
                className="flex size-11 shrink-0 items-center justify-center rounded-full border border-[#DCCFBD]"
            >
                <Phone className="size-4" aria-hidden="true" />
            </a>
            {look.next && !asking && (
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => onMove(look.next!.status)}
                    className="min-h-11 shrink-0 cursor-pointer rounded-xl bg-ember-charcoal px-4 text-[15px] font-bold text-ember-cream disabled:opacity-60"
                >
                    {look.next.label}
                </button>
            )}
            {late && !asking && (
                <button
                    type="button"
                    onClick={() => setAsking(true)}
                    className="min-h-11 shrink-0 cursor-pointer px-2 text-[13px] font-bold text-[#8F3212]"
                >
                    No-show
                </button>
            )}
            {late && asking && (
                <div
                    role="alertdialog"
                    aria-label={`Mark ${b.name} as a no-show`}
                    className="flex w-full flex-wrap items-center gap-2 rounded-xl border-2 border-ember-danger p-2.5"
                >
                    <span className="min-w-[200px] flex-1 text-sm font-bold text-[#7A1F15]">
                        Nobody came? This frees the table and can’t be undone
                        here.
                        {b.cardHeld &&
                            ' It doesn’t charge the held card; a manager does that in the admin.'}
                    </span>
                    <button
                        type="button"
                        onClick={() => setAsking(false)}
                        className="min-h-11 cursor-pointer rounded-xl bg-ember-charcoal px-4 text-sm font-bold text-ember-cream"
                    >
                        Back
                    </button>
                    <button
                        type="button"
                        disabled={busy}
                        onClick={() => onMove('no_show')}
                        className="min-h-11 cursor-pointer rounded-xl border-[1.5px] border-ember-danger px-4 text-sm font-bold text-ember-danger disabled:opacity-60"
                    >
                        Yes, no-show
                    </button>
                </div>
            )}
        </div>
    );
}
