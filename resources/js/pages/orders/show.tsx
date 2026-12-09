import { Head, Link, router } from '@inertiajs/react';
import { Bike, Check, Clock, Flame, Phone, Star } from 'lucide-react';
import { useState } from 'react';
import { useLiveReload } from '@/hooks/use-live-reload';
import AppLogoIcon from '@/components/app-logo-icon';
import { money } from '@/lib/menu';
import { cn } from '@/lib/utils';
import { contact, home, menu } from '@/routes';
import { cancel, pay, rate } from '@/routes/orders';

type Step = {
    label: string;
    detail: string;
    time: string | null;
    state: 'done' | 'active' | 'upcoming';
};

type Props = {
    emailedTo: string | null;
    justPlaced: boolean;
    tracking: {
        steps: Step[];
        arrival: string | null;
        minutesLeft: number | null;
        progress: number;
        riderProgress: number | null;
        cookingStarts: string | null;
        live: boolean;
    };
    order: {
        number: string;
        status: string;
        statusLabel: string;
        rating: number | null;
        canRate: boolean;
        canCancel: boolean;
        fulfilment: 'delivery' | 'pickup';
        scheduledFor: string | null;
        placedAt: string | null;
        address: string | null;
        payment: string;
        paid: boolean;
        awaitingPayment: boolean;
        firstName: string;
        items: {
            name: string;
            quantity: number;
            choices: string;
            note: string | null;
            lineTotal: number;
        }[];
        itemCount: number;
        subtotal: number;
        discount: number;
        promoCode: string | null;
        refunded: number;
        canReport: boolean;
        rewardName: string | null;
        rewardValue: number;
        deliveryFee: number;
        serviceFee: number;
        tax: number;
        /** "VAT (included)" or "Tax". */
        taxLabel: string;
        tip: number;
        total: number;
    };
    restaurant: { address: string; phone: string };
};

const telHref = (phone: string) => `tel:${phone.replace(/[^\d+]/g, '')}`;

export default function OrderTracking({
    emailedTo,
    justPlaced,
    tracking,
    order,
    restaurant,
}: Props) {
    const delivery = order.fulfilment === 'delivery';
    const scheduledWaiting =
        order.status === 'received' && order.scheduledFor !== null;

    useLiveReload(`order.${order.number}`, ['tracking', 'order'], {
        fallbackMs: 15000,
        enabled: tracking.live,
    });

    if (order.awaitingPayment) {
        return (
            <>
                <Head title={`Order ${order.number}`} />
                <main
                    id="main"
                    className="mx-auto flex max-w-[640px] flex-col items-center gap-5 px-5 py-20 text-center"
                >
                    <div className="flex size-24 items-center justify-center rounded-full bg-ember-gold">
                        <Clock
                            className="size-12"
                            strokeWidth={2.2}
                            aria-hidden="true"
                        />
                    </div>
                    <span className="text-sm font-bold tracking-[2px] text-ember-link uppercase">
                        Order {order.number}
                    </span>
                    <h1 className="font-display text-[44px] leading-[1.05] font-semibold">
                        Almost there
                    </h1>
                    <p className="text-lg text-ember-text">
                        We haven’t received your payment yet, so the kitchen
                        hasn’t started.
                    </p>
                    <Link
                        href={pay(order.number)}
                        className="rounded-full bg-ember-flame px-7 py-4 font-bold text-ember-charcoal"
                    >
                        Finish paying · {money(order.total)}
                    </Link>
                </main>
            </>
        );
    }

    const { title, sub } = headline(order, tracking, delivery);

    return (
        <>
            <Head title={`Order ${order.number}`} />
            <main
                id="main"
                className="mx-auto flex max-w-[1240px] flex-col gap-7 px-5 pt-10 pb-24 md:px-8"
            >
                {justPlaced && (
                    <p
                        role="status"
                        className="flex items-center gap-2.5 rounded-2xl bg-[#E3F0D8] px-4 py-3 font-bold text-ember-success"
                    >
                        <Check
                            className="size-5 shrink-0"
                            strokeWidth={2.4}
                            aria-hidden="true"
                        />
                        Thanks, {order.firstName}! Your order is placed.
                        {emailedTo && ` We’ve emailed a copy to ${emailedTo}.`}
                    </p>
                )}

                <div className="flex flex-wrap items-end justify-between gap-5">
                    <div className="flex flex-col gap-2.5">
                        <span
                            className={cn(
                                'flex items-center gap-2 self-start rounded-full px-3.5 py-1.5 text-[13px] font-bold',
                                order.status === 'cancelled'
                                    ? 'bg-[#FBE3D6] text-[#7A1F15]'
                                    : 'bg-ember-charcoal text-ember-gold',
                            )}
                        >
                            {tracking.live && (
                                <span className="size-2 animate-pulse rounded-full bg-ember-flame motion-reduce:animate-none" />
                            )}
                            {order.statusLabel} · Order {order.number}
                        </span>
                        <h1
                            aria-live="polite"
                            className="font-display text-[38px] leading-[1.05] font-semibold md:text-5xl"
                        >
                            {title}
                        </h1>
                        <p className="text-lg text-ember-text">{sub}</p>
                    </div>
                    {tracking.arrival && order.status !== 'cancelled' && (
                        <div className="flex min-w-[240px] flex-col gap-1 rounded-3xl bg-ember-charcoal px-7 py-5 text-ember-cream">
                            <span className="text-[13px] text-[#CFC4B4]">
                                {order.status === 'completed'
                                    ? delivery
                                        ? 'Delivered at'
                                        : 'Collected at'
                                    : delivery
                                      ? 'Estimated arrival'
                                      : 'Ready around'}
                            </span>
                            <span className="font-display text-[40px] leading-[1.05] font-semibold text-ember-gold">
                                {tracking.minutesLeft !== null &&
                                !scheduledWaiting
                                    ? tracking.minutesLeft <= 1
                                        ? 'Any minute'
                                        : `${tracking.minutesLeft} min`
                                    : tracking.arrival}
                            </span>
                            {tracking.minutesLeft !== null &&
                                !scheduledWaiting && (
                                    <span className="text-sm text-[#E9DFD0]">
                                        Around {tracking.arrival}
                                    </span>
                                )}
                            <div className="mt-2.5 h-1.5 overflow-hidden rounded-full bg-[#3A352F]">
                                <div
                                    className="h-full rounded-full bg-ember-flame transition-[width] duration-700"
                                    style={{ width: `${tracking.progress}%` }}
                                />
                            </div>
                        </div>
                    )}
                </div>

                <div className="flex flex-col gap-7 lg:flex-row lg:items-start">
                    <div className="flex min-w-0 flex-1 flex-col gap-5">
                        {delivery && order.status !== 'cancelled' && (
                            <RouteMap
                                riderProgress={tracking.riderProgress}
                                done={order.status === 'completed'}
                                address={order.address}
                            />
                        )}

                        {scheduledWaiting && (
                            <div className="flex flex-col gap-3 rounded-3xl border-2 border-ember-gold bg-white p-[22px]">
                                <div className="flex items-start gap-3">
                                    <span
                                        aria-hidden="true"
                                        className="flex size-11 shrink-0 items-center justify-center rounded-[14px] bg-[#FBEBD0]"
                                    >
                                        <Clock className="size-5" />
                                    </span>
                                    <div className="flex flex-col gap-0.5">
                                        <span className="text-base font-bold">
                                            Scheduled for {order.scheduledFor}
                                        </span>
                                        <span className="text-sm text-ember-text">
                                            Live tracking starts when cooking
                                            begins at about{' '}
                                            {tracking.cookingStarts}.
                                        </span>
                                    </div>
                                </div>
                                {order.canCancel && (
                                    <CancelScheduled number={order.number} />
                                )}
                            </div>
                        )}

                        {order.status === 'preparing' && (
                            <InfoCard
                                icon={<Flame className="size-7" />}
                                title="Our kitchen is preparing your order"
                            >
                                {delivery
                                    ? 'We’ll send a rider as soon as it’s ready, so it arrives hot.'
                                    : 'We’ll have it packed and waiting at the counter.'}
                            </InfoCard>
                        )}

                        {order.status === 'ready' && !delivery && (
                            <InfoCard
                                icon={<Check className="size-7" />}
                                title="Ready at the counter"
                            >
                                Pick it up at {restaurant.address}. Quote order{' '}
                                {order.number}.
                            </InfoCard>
                        )}

                        {order.status === 'out_for_delivery' && (
                            <div className="flex flex-wrap items-center gap-5 rounded-3xl border border-ember-line bg-white p-5">
                                <span
                                    aria-hidden="true"
                                    className="flex size-[72px] items-center justify-center rounded-full bg-ember-charcoal text-ember-gold"
                                >
                                    <Bike className="size-8" />
                                </span>
                                <div className="flex min-w-[200px] flex-1 flex-col gap-1">
                                    <span className="text-[17px] font-bold">
                                        Your rider is on the way
                                    </span>
                                    <span className="text-sm text-ember-text">
                                        Ember House delivery team
                                    </span>
                                    {tracking.minutesLeft !== null && (
                                        <span className="text-[13px] text-ember-caption">
                                            Arriving in about{' '}
                                            {Math.max(1, tracking.minutesLeft)}{' '}
                                            min
                                        </span>
                                    )}
                                </div>
                                <a
                                    href={telHref(restaurant.phone)}
                                    className="flex h-12 items-center gap-2 rounded-full bg-ember-flame px-5 font-bold text-ember-charcoal"
                                >
                                    <Phone
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Call us
                                </a>
                            </div>
                        )}

                        {order.status === 'completed' && (
                            <RateMeal
                                number={order.number}
                                rating={order.rating}
                                canRate={order.canRate}
                            />
                        )}

                        {order.status === 'cancelled' && (
                            <div
                                role="status"
                                className="flex flex-wrap items-center justify-between gap-2.5 rounded-[20px] border border-ember-line bg-white p-[18px]"
                            >
                                <span className="font-bold">
                                    This order was cancelled.
                                </span>
                                <Link
                                    href={menu()}
                                    className="flex h-11 items-center rounded-full bg-ember-flame px-[18px] font-bold text-ember-charcoal"
                                >
                                    Order again
                                </Link>
                            </div>
                        )}
                    </div>

                    <div className="flex w-full flex-col gap-5 lg:w-[380px] lg:shrink-0">
                        <section
                            aria-label="Order progress"
                            className="rounded-3xl border border-ember-line bg-white p-[26px]"
                        >
                            <h2 className="mb-[18px] font-display text-[22px] font-semibold">
                                Order progress
                            </h2>
                            <ol className="flex flex-col">
                                {tracking.steps.map((step, i) => (
                                    <li
                                        key={step.label}
                                        aria-current={
                                            step.state === 'active'
                                                ? 'step'
                                                : undefined
                                        }
                                        className="flex gap-3.5"
                                    >
                                        <div className="flex flex-col items-center">
                                            <span
                                                className={cn(
                                                    'flex size-7 shrink-0 items-center justify-center rounded-full border-2',
                                                    step.state === 'done' &&
                                                        'border-ember-flame bg-ember-flame text-ember-charcoal',
                                                    step.state === 'active' &&
                                                        'border-ember-flame bg-white',
                                                    step.state === 'upcoming' &&
                                                        'border-[#DCCFBD] bg-white',
                                                )}
                                            >
                                                {step.state === 'done' && (
                                                    <Check
                                                        className="size-4"
                                                        strokeWidth={3}
                                                        aria-hidden="true"
                                                    />
                                                )}
                                                {step.state === 'active' && (
                                                    <span className="size-2.5 animate-pulse rounded-full bg-ember-flame motion-reduce:animate-none" />
                                                )}
                                            </span>
                                            {i < tracking.steps.length - 1 && (
                                                <span
                                                    className={cn(
                                                        'min-h-7 w-0.5 flex-1',
                                                        step.state === 'done'
                                                            ? 'bg-ember-flame'
                                                            : 'bg-[#E4D8C6]',
                                                    )}
                                                />
                                            )}
                                        </div>
                                        <div className="flex flex-1 justify-between gap-2.5 pb-[18px]">
                                            <div className="flex flex-col gap-0.5">
                                                <span
                                                    className={cn(
                                                        'font-bold',
                                                        step.state ===
                                                            'upcoming' &&
                                                            'text-ember-caption',
                                                    )}
                                                >
                                                    {step.label}
                                                </span>
                                                <span className="text-[13px] text-ember-caption">
                                                    {step.detail}
                                                </span>
                                            </div>
                                            <span className="text-[13px] whitespace-nowrap text-ember-text">
                                                {step.time}
                                            </span>
                                        </div>
                                    </li>
                                ))}
                            </ol>
                        </section>

                        <section
                            aria-label="What you ordered"
                            className="rounded-3xl border border-ember-line bg-white p-[26px]"
                        >
                            <h2 className="mb-3 font-display text-[22px] font-semibold">
                                Your order
                            </h2>
                            <ul className="flex flex-col gap-3">
                                {order.items.map((item, i) => (
                                    <li
                                        key={i}
                                        className="flex justify-between gap-4 text-sm"
                                    >
                                        <span className="flex flex-col gap-0.5">
                                            <span className="font-bold">
                                                {item.quantity} × {item.name}
                                            </span>
                                            {item.choices && (
                                                <span className="text-xs text-ember-caption">
                                                    {item.choices}
                                                </span>
                                            )}
                                            {item.note && (
                                                <span className="text-xs text-ember-caption">
                                                    Note: {item.note}
                                                </span>
                                            )}
                                        </span>
                                        <span className="font-bold">
                                            {money(item.lineTotal)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <dl className="mt-4 flex flex-col gap-1.5 border-t border-dashed border-[#DCCFBD] pt-4 text-sm text-ember-text">
                                <Row
                                    label="Subtotal"
                                    value={money(order.subtotal)}
                                />
                                {order.discount > 0 && (
                                    <Row
                                        label={`Promo ${order.promoCode ?? ''}`}
                                        value={`−${money(order.discount)}`}
                                    />
                                )}
                                {order.rewardValue > 0 && (
                                    <Row
                                        label={order.rewardName ?? 'Reward'}
                                        value={`−${money(order.rewardValue)}`}
                                    />
                                )}
                                {delivery && (
                                    <Row
                                        label="Delivery"
                                        value={
                                            order.deliveryFee > 0
                                                ? money(order.deliveryFee)
                                                : 'Free'
                                        }
                                    />
                                )}
                                <Row
                                    label="Service fee"
                                    value={money(order.serviceFee)}
                                />
                                <Row label={order.taxLabel} value={money(order.tax)} />
                                {order.tip > 0 && (
                                    <Row
                                        label="Rider tip"
                                        value={money(order.tip)}
                                    />
                                )}
                                <div className="mt-1 flex justify-between text-base font-bold text-ember-charcoal">
                                    <dt>Total</dt>
                                    <dd>{money(order.total)}</dd>
                                </div>
                                {order.refunded > 0 && (
                                    <Row
                                        label="Refunded"
                                        value={`−${money(order.refunded)}`}
                                    />
                                )}
                            </dl>
                            <p className="mt-3 text-xs text-ember-caption">
                                {order.payment}
                                {order.paid ? ' · Paid' : ''}
                            </p>
                        </section>

                        {order.canReport && (
                            <Link
                                href={contact.url({
                                    query: { order: order.number },
                                })}
                                className="flex min-h-12 items-center justify-between rounded-[14px] border border-ember-line bg-white px-4 text-[15px] font-bold"
                            >
                                Report a problem with my order
                                <span aria-hidden="true">→</span>
                            </Link>
                        )}
                        <p className="text-sm text-ember-text">
                            Questions? Call us on{' '}
                            <a
                                href={telHref(restaurant.phone)}
                                className="font-bold text-ember-charcoal"
                            >
                                {restaurant.phone}
                            </a>{' '}
                            and quote {order.number}.
                        </p>
                    </div>
                </div>
            </main>
        </>
    );
}

function headline(
    order: Props['order'],
    tracking: Props['tracking'],
    delivery: boolean,
): { title: string; sub: string } {
    switch (order.status) {
        case 'received':
            return order.scheduledFor
                ? {
                      title: `See you ${order.scheduledFor.split(' · ')[0]}`,
                      sub: `Your order is booked in for ${order.scheduledFor}.`,
                  }
                : {
                      title: 'We’ve got your order',
                      sub: 'The kitchen will start on it in a moment.',
                  };
        case 'preparing':
            return {
                title: 'Your food is on the fire',
                sub: delivery
                    ? 'We’ll send it out as soon as it’s ready.'
                    : 'We’ll let you know when it’s ready to collect.',
            };
        case 'ready':
            return delivery
                ? {
                      title: 'Packed and ready',
                      sub: 'Waiting for your rider to pick it up.',
                  }
                : {
                      title: 'Ready to collect',
                      sub: 'Come and pick it up at the counter.',
                  };
        case 'out_for_delivery':
            return {
                title: 'On its way',
                sub: tracking.steps[2]?.time
                    ? `Your rider left at ${tracking.steps[2].time}.`
                    : 'Your rider has picked it up.',
            };
        case 'completed':
            return {
                title: delivery ? 'Delivered. Enjoy!' : 'Collected. Enjoy!',
                sub: 'Thanks for eating with Ember House.',
            };
        case 'cancelled':
            return {
                title: 'Order cancelled',
                sub: 'Call us if you have any questions about this order.',
            };
        default:
            return { title: order.statusLabel, sub: '' };
    }
}

/* An illustrated route (not a real map). The rider's dot moves along it based on the time since they left. */
const ROUTE: [number, number][] = [
    [120, 420],
    [120, 300],
    [420, 300],
    [420, 140],
    [680, 140],
];

function pointAlong(fraction: number): [number, number] {
    const segments = ROUTE.slice(1).map((p, i) => ({
        from: ROUTE[i],
        to: p,
        len: Math.hypot(p[0] - ROUTE[i][0], p[1] - ROUTE[i][1]),
    }));
    let remaining = segments.reduce((n, s) => n + s.len, 0) * fraction;

    for (const s of segments) {
        if (remaining <= s.len) {
            const t = remaining / s.len;

            return [
                s.from[0] + (s.to[0] - s.from[0]) * t,
                s.from[1] + (s.to[1] - s.from[1]) * t,
            ];
        }

        remaining -= s.len;
    }

    return ROUTE[ROUTE.length - 1];
}

function RouteMap({
    riderProgress,
    done,
    address,
}: {
    riderProgress: number | null;
    done: boolean;
    address: string | null;
}) {
    const total = 840;
    const progress = done ? 1 : (riderProgress ?? 0);
    const [rx, ry] = pointAlong(progress);
    const blocks = [
        [20, 20, 80, 100],
        [140, 20, 260, 100],
        [440, 20, 220, 100],
        [700, 20, 90, 100],
        [20, 160, 80, 120],
        [440, 160, 100, 120],
        [560, 160, 100, 120],
        [700, 160, 90, 120],
        [20, 320, 80, 80],
        [140, 320, 260, 80],
        [440, 320, 220, 80],
        [700, 320, 90, 80],
    ];

    return (
        <div className="overflow-hidden rounded-[28px] border border-ember-line bg-white">
            <div className="relative aspect-[800/520] w-full overflow-hidden bg-[#EFE6D6]">
                <svg
                    viewBox="0 0 800 520"
                    className="absolute inset-0 block size-full"
                    role="img"
                    aria-label="Illustration of the route from Ember House to your address"
                >
                    <rect width="800" height="520" fill="#EFE6D6" />
                    <path
                        d="M0 470 C 180 440, 260 500, 420 470 S 680 430, 800 460 L 800 520 L 0 520 Z"
                        fill="#D3E2E6"
                    />
                    <rect
                        x="150"
                        y="160"
                        width="250"
                        height="120"
                        rx="14"
                        fill="#D7E4C3"
                    />
                    {blocks.map(([x, y, w, h]) => (
                        <rect
                            key={`${x}-${y}`}
                            x={x}
                            y={y}
                            width={w}
                            height={h}
                            rx="10"
                            fill="#E4D9C5"
                        />
                    ))}
                    <g stroke="#FFFFFF" strokeWidth="20" strokeLinecap="round">
                        <line x1="0" y1="140" x2="800" y2="140" />
                        <line x1="0" y1="300" x2="800" y2="300" />
                        <line x1="0" y1="420" x2="800" y2="420" />
                        <line x1="120" y1="0" x2="120" y2="440" />
                        <line x1="420" y1="0" x2="420" y2="440" />
                        <line x1="680" y1="0" x2="680" y2="440" />
                    </g>
                    <polyline
                        points={ROUTE.map((p) => p.join(',')).join(' ')}
                        fill="none"
                        stroke="#1C1A17"
                        strokeOpacity="0.35"
                        strokeWidth="6"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        strokeDasharray="2 12"
                    />
                    <polyline
                        points={ROUTE.map((p) => p.join(',')).join(' ')}
                        fill="none"
                        stroke="#E85D2A"
                        strokeWidth="8"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        strokeDasharray={`${total * progress} ${total}`}
                        className="transition-[stroke-dasharray] duration-1000"
                    />
                </svg>
                <MapPin label="Ember House" left={15} top={80.77} dark>
                    <AppLogoIcon className="size-5 text-ember-flame" />
                </MapPin>
                <MapPin label="You" left={85} top={26.92}>
                    <span className="size-3 rounded-full bg-ember-charcoal" />
                </MapPin>
                {riderProgress !== null && !done && (
                    <div
                        className="absolute z-[3] -translate-x-1/2 -translate-y-1/2 transition-[left,top] duration-1000"
                        style={{
                            left: `${(rx / 800) * 100}%`,
                            top: `${(ry / 520) * 100}%`,
                        }}
                    >
                        <span className="flex size-12 items-center justify-center rounded-full border-4 border-white bg-ember-flame text-ember-charcoal shadow-[0_0_0_8px_rgba(232,93,42,0.25)]">
                            <Bike className="size-5" aria-hidden="true" />
                        </span>
                        <span className="sr-only">Your rider</span>
                    </div>
                )}
            </div>
            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-ember-line px-5 py-4">
                <span className="text-sm text-ember-text">
                    Delivering to {address ?? 'your address'}
                </span>
                {riderProgress !== null && (
                    <span className="text-[13px] text-ember-caption">
                        Rider position is estimated from when they left
                    </span>
                )}
            </div>
        </div>
    );
}

function MapPin({
    label,
    left,
    top,
    dark = false,
    children,
}: {
    label: string;
    left: number;
    top: number;
    dark?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div
            className="absolute z-[2] flex -translate-x-1/2 -translate-y-full flex-col items-center"
            style={{ left: `${left}%`, top: `${top}%` }}
        >
            <span
                className={cn(
                    'mb-1 rounded-full px-2.5 py-1 text-xs font-bold whitespace-nowrap',
                    dark
                        ? 'bg-ember-charcoal text-ember-cream'
                        : 'bg-white text-ember-charcoal',
                )}
            >
                {label}
            </span>
            <span
                className={cn(
                    'flex size-10 items-center justify-center rounded-full border-[3px] border-white',
                    dark ? 'bg-ember-charcoal' : 'bg-ember-gold',
                )}
            >
                {children}
            </span>
        </div>
    );
}

function InfoCard({
    icon,
    title,
    children,
}: {
    icon: React.ReactNode;
    title: string;
    children: React.ReactNode;
}) {
    return (
        <div className="flex items-center gap-5 rounded-3xl border border-ember-line bg-white p-5">
            <span
                aria-hidden="true"
                className="flex size-[72px] shrink-0 items-center justify-center rounded-[18px] bg-[#FBE3D6] text-ember-link"
            >
                {icon}
            </span>
            <div className="flex flex-1 flex-col gap-1">
                <span className="text-[17px] font-bold">{title}</span>
                <span className="text-sm text-ember-text">{children}</span>
            </div>
        </div>
    );
}

function CancelScheduled({ number }: { number: string }) {
    const [asking, setAsking] = useState(false);

    return asking ? (
        <div
            role="alertdialog"
            aria-label="Cancel scheduled order"
            className="flex flex-col gap-2.5 rounded-2xl border-2 border-ember-danger p-3.5"
        >
            <span className="font-bold text-[#7A1F15]">
                Cancel this scheduled order?
            </span>
            <span className="text-sm text-ember-text">
                Card payments are refunded in full. This can’t be undone.
            </span>
            <div className="flex flex-wrap gap-2">
                <button
                    type="button"
                    onClick={() => setAsking(false)}
                    className="h-11 cursor-pointer rounded-full bg-ember-charcoal px-4 text-sm font-bold text-ember-cream"
                >
                    Keep it
                </button>
                <button
                    type="button"
                    onClick={() =>
                        router.post(
                            cancel.url(number),
                            {},
                            { preserveScroll: true },
                        )
                    }
                    className="h-11 cursor-pointer rounded-full border-[1.5px] border-ember-danger px-4 text-sm font-bold text-ember-danger"
                >
                    Yes, cancel it
                </button>
            </div>
        </div>
    ) : (
        <button
            type="button"
            onClick={() => setAsking(true)}
            className="h-11 cursor-pointer self-start rounded-full border-[1.5px] border-ember-charcoal px-[18px] text-sm font-bold"
        >
            Cancel order
        </button>
    );
}

function RateMeal({
    number,
    rating,
    canRate,
}: {
    number: string;
    rating: number | null;
    canRate: boolean;
}) {
    const [current, setCurrent] = useState(rating);

    const pick = (stars: number) => {
        setCurrent(stars);
        router.post(
            rate.url(number),
            { rating: stars },
            { preserveScroll: true, preserveState: true },
        );
    };

    return (
        <div className="flex flex-col gap-4 rounded-3xl bg-ember-charcoal p-7 text-ember-cream">
            <div className="flex flex-col gap-1.5">
                <span className="font-display text-[28px] font-semibold">
                    How was your meal?
                </span>
                <span className="text-[15px] text-[#CFC4B4]">
                    Your rating helps our kitchen keep the fire burning bright.
                </span>
            </div>
            {canRate && (
                <div
                    role="group"
                    aria-label="Rate your meal"
                    className="flex gap-2"
                >
                    {[1, 2, 3, 4, 5].map((s) => (
                        <button
                            key={s}
                            type="button"
                            onClick={() => pick(s)}
                            aria-label={`${s} ${s === 1 ? 'star' : 'stars'}`}
                            aria-pressed={current === s}
                            className="flex size-[52px] cursor-pointer items-center justify-center rounded-[14px] border border-[#3A352F] bg-[#24211D]"
                        >
                            <Star
                                className={cn(
                                    'size-6',
                                    current !== null && s <= current
                                        ? 'fill-ember-gold text-ember-gold'
                                        : 'text-[#6B6258]',
                                )}
                                aria-hidden="true"
                            />
                        </button>
                    ))}
                </div>
            )}
            {current !== null && (
                <span role="status" className="font-bold text-ember-gold">
                    {current >= 4
                        ? 'Thank you! We’re glad you enjoyed it.'
                        : 'Thanks for telling us. We’ll do better next time.'}
                </span>
            )}
            <div className="flex flex-wrap gap-3">
                <Link
                    href={menu()}
                    className="rounded-full bg-ember-flame px-[26px] py-[15px] font-bold text-ember-charcoal"
                >
                    Order again
                </Link>
                <Link
                    href={home()}
                    className="rounded-full border-[1.5px] border-[#6B6258] px-6 py-3.5 font-bold text-ember-cream"
                >
                    Back to home
                </Link>
            </div>
        </div>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex justify-between">
            <dt>{label}</dt>
            <dd>{value}</dd>
        </div>
    );
}
