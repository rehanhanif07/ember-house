import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CalendarDays,
    CreditCard,
    Heart,
    House,
    LogOut,
    MapPin,
    ShoppingBag,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import type {
    ComponentProps,
    ComponentType,
    FormEvent,
    ReactNode,
} from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import {
    DeleteAccount,
    SecuritySection,
} from '@/components/account/security-section';
import type { Security } from '@/components/account/security-section';
import { BirthdayFields } from '@/components/birthday-fields';
import { AddressSuggest } from '@/components/site/address-suggest';
import { LocationPicker } from '@/components/site/location-picker';
import type { MapPin as MapSettings } from '@/components/site/restaurant-map';
import type { BirthdayPart } from '@/components/birthday-fields';
import { useInitials } from '@/hooks/use-initials';
import { useCart } from '@/lib/cart';
import { earnText } from '@/lib/club';
import type { ClubCard } from '@/lib/club';
import { money } from '@/lib/menu';
import { region } from '@/lib/region';
import { cn } from '@/lib/utils';
import { account, checkout, logout, menu } from '@/routes';
import {
    defaultMethod as makeDefaultAddress,
    destroy as destroyAddress,
    store as storeAddress,
} from '@/routes/account/addresses';
import {
    defaultMethod as makeDefaultCard,
    destroy as destroyCard,
} from '@/routes/account/cards';
import { update as updateProfile } from '@/routes/account/profile';
import { destroy as unfavourite } from '@/routes/favourites';
import { cancel as cancelOrder, show as showOrder } from '@/routes/orders';
import {
    create as bookTable,
    show as showBooking,
} from '@/routes/reservations';

type Tab =
    | 'overview'
    | 'orders'
    | 'bookings'
    | 'favorites'
    | 'addresses'
    | 'payments'
    | 'profile';

type OrderSummary = {
    number: string;
    status: string;
    statusLabel: string;
    fulfilment: string;
    date: string | null;
    total: number;
    itemCount: number;
    summary: string;
    image: string | null;
    items: {
        name: string;
        quantity: number;
        choices: string;
        lineTotal: number;
    }[];
    canCancel: boolean;
};

type ReorderLine = {
    dishId: number;
    slug: string;
    name: string;
    image: string | null;
    unit: number;
    qty: number;
    choiceIds: number[];
    note: string;
    detail: string;
};

type Booking = {
    reference: string;
    when: string;
    partySize: number;
    status: string;
    statusLabel: string;
    seating: string;
};

type Address = {
    id: number;
    label: string | null;
    line1: string;
    line2: string | null;
    city: string;
    postcode: string;
    instructions: string | null;
    isDefault: boolean;
};

type Props = {
    tab: Tab;
    profile: {
        name: string;
        firstName: string;
        lastName: string;
        email: string;
        phone: string | null;
        memberSince: string | null;
        birthday: string | null;
        emailVerified: boolean;
    };
    club: ClubCard | null;
    liveOrder: OrderSummary | null;
    upcomingOrders: OrderSummary[];
    pastOrders: (OrderSummary & { reorder: ReorderLine[] | null })[];
    orderCount: number;
    bookings: { upcoming: Booking[]; past: Booking[] };
    favorites: {
        slug: string;
        name: string;
        price: number;
        image: string | null;
        available: boolean;
    }[];
    addresses: Address[];
    freeCancelHours: number;
    cardsEnabled: boolean;
    /** For dropping a pin on a new address (Addresses tab only). */
    map: MapSettings | null;
    security: Security;
    /** "Visa •••• 4242", or null with no saved card. */
    defaultCard: string | null;
    /** Only filled on the Payment methods tab; null when Stripe didn't answer. */
    cards: SavedCard[] | null;
};

type SavedCard = {
    id: string;
    brand: string;
    last4: string;
    expires: string;
    default: boolean;
};

const TABS: {
    key: Tab;
    label: string;
    icon: ComponentType<{ className?: string }>;
}[] = [
    { key: 'overview', label: 'Overview', icon: House },
    { key: 'orders', label: 'Orders', icon: ShoppingBag },
    { key: 'bookings', label: 'Bookings', icon: CalendarDays },
    { key: 'favorites', label: 'Favorites', icon: Heart },
    { key: 'addresses', label: 'Addresses', icon: MapPin },
    { key: 'payments', label: 'Payment methods', icon: CreditCard },
    { key: 'profile', label: 'Profile and settings', icon: UserRound },
];

const dishHref = (slug: string) =>
    `${menu().url}?dish=${encodeURIComponent(slug)}`;

export default function Account(props: Props) {
    const { profile, tab } = props;
    const getInitials = useInitials();

    const go = (key: Tab) =>
        router.get(
            account.url({ query: key === 'overview' ? {} : { tab: key } }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );

    return (
        <>
            <Head title="Your account" />

            <div className="bg-ember-charcoal text-ember-cream">
                <div className="mx-auto flex max-w-[1240px] flex-wrap items-center gap-[22px] px-5 pt-10 pb-12 md:px-8">
                    <span
                        aria-hidden="true"
                        className="flex size-16 shrink-0 items-center justify-center rounded-full bg-ember-gold font-display text-2xl font-semibold text-ember-charcoal md:size-[84px] md:text-[32px]"
                    >
                        {getInitials(profile.name)}
                    </span>
                    <div className="flex min-w-0 flex-col gap-1">
                        <h1 className="font-display text-[34px] leading-[1.05] font-semibold md:text-[42px]">
                            Hi, {profile.firstName}
                        </h1>
                        <span className="truncate text-[15px] text-[#CFC4B4]">
                            {profile.email}
                            {profile.memberSince &&
                                ` · Member since ${profile.memberSince}`}
                        </span>
                    </div>
                </div>
            </div>

            <main
                id="main"
                className="mx-auto flex max-w-[1240px] flex-col gap-8 px-5 pt-9 pb-24 md:px-8 lg:flex-row lg:items-start"
            >
                <nav
                    aria-label="Account"
                    className="flex shrink-0 [scrollbar-width:none] gap-2 overflow-x-auto pb-1 lg:sticky lg:top-6 lg:w-[260px] lg:flex-col lg:gap-1 lg:overflow-visible lg:rounded-[22px] lg:border lg:border-ember-line lg:bg-white lg:p-2.5"
                >
                    {TABS.filter(
                        (t) => t.key !== 'payments' || props.cardsEnabled,
                    ).map((t) => (
                        <button
                            key={t.key}
                            type="button"
                            aria-current={tab === t.key ? 'page' : undefined}
                            onClick={() => go(t.key)}
                            className={cn(
                                'flex min-h-[42px] shrink-0 cursor-pointer items-center gap-2 rounded-full border px-4 text-left text-sm font-bold whitespace-nowrap lg:min-h-12 lg:w-full lg:gap-3 lg:rounded-[14px] lg:border-0 lg:text-[15px]',
                                tab === t.key
                                    ? 'border-ember-charcoal bg-ember-charcoal text-ember-cream'
                                    : 'border-[#DCCFBD] bg-white text-ember-charcoal hover:bg-ember-cream lg:font-medium',
                            )}
                        >
                            <t.icon
                                aria-hidden="true"
                                className={cn(
                                    'size-[18px] shrink-0',
                                    tab === t.key
                                        ? 'text-ember-gold'
                                        : 'text-ember-link',
                                )}
                            />
                            {t.label}
                        </button>
                    ))}
                    {/* Set apart: an action, not a page. */}
                    <span
                        aria-hidden="true"
                        className="hidden lg:mx-2 lg:my-1.5 lg:block lg:border-t lg:border-[#F0E6D8]"
                    />
                    <Link
                        href={logout()}
                        as="button"
                        className="flex min-h-[42px] shrink-0 cursor-pointer items-center gap-2 rounded-full border border-[#DCCFBD] bg-white px-4 text-left text-sm font-bold whitespace-nowrap text-[#8F3212] hover:bg-[#FBE3D6] lg:min-h-12 lg:w-full lg:gap-3 lg:rounded-[14px] lg:border-0 lg:text-[15px]"
                    >
                        <LogOut
                            aria-hidden="true"
                            className="size-[18px] shrink-0"
                        />
                        Sign out
                    </Link>
                </nav>

                <div className="min-w-0 flex-1">
                    {tab === 'overview' && <Overview {...props} go={go} />}
                    {tab === 'orders' && <Orders {...props} />}
                    {tab === 'bookings' && <Bookings {...props} />}
                    {tab === 'favorites' && <Favorites {...props} />}
                    {tab === 'addresses' && <Addresses {...props} />}
                    {tab === 'payments' && <PaymentMethods {...props} />}
                    {tab === 'profile' && <Profile {...props} />}
                </div>
            </main>
        </>
    );
}

/* ---------- Overview ---------- */

function Overview({
    club,
    liveOrder,
    upcomingOrders,
    pastOrders,
    orderCount,
    favorites,
    addresses,
    bookings,
    cardsEnabled,
    defaultCard,
    go,
}: Props & { go: (t: Tab) => void }) {
    const defaultAddress = addresses.find((a) => a.isDefault) ?? addresses[0];
    const nextBooking = bookings.upcoming[0];

    return (
        <div className="flex flex-col gap-8">
            {(club || liveOrder) && (
                <div className="grid gap-4 md:grid-cols-2">
                    {club && (
                        <section
                            aria-label="Ember rewards"
                            className="flex flex-col gap-3 rounded-3xl bg-ember-charcoal p-6 text-ember-cream"
                        >
                            <span className="flex items-center justify-between text-[13px] font-bold tracking-[1.5px] text-ember-gold uppercase">
                                Ember rewards
                                <AppLogoIcon className="size-[22px] text-ember-flame" />
                            </span>
                            <span className="font-display text-[40px] leading-none font-semibold">
                                {club.points.toLocaleString('en-US')}{' '}
                                <span className="text-lg text-[#CFC4B4]">
                                    points
                                </span>
                            </span>
                            <span
                                aria-hidden="true"
                                className="h-2 overflow-hidden rounded-full bg-[#3A352F]"
                            >
                                <span
                                    className="block h-full rounded-full bg-ember-gold"
                                    style={{
                                        width: `${club.next?.percent ?? 100}%`,
                                    }}
                                />
                            </span>
                            <span className="text-sm text-[#E9DFD0]">
                                {club.next
                                    ? `${club.next.toGo.toLocaleString('en-US')} more points for “${club.next.name}”.`
                                    : 'Enough points for every reward.'}{' '}
                                {earnText(club)}.
                            </span>
                            {club.treat && (
                                <span className="self-start rounded-full bg-ember-gold px-4 py-1.5 text-sm font-bold text-ember-charcoal">
                                    {club.treat}
                                </span>
                            )}
                        </section>
                    )}
                    {liveOrder && (
                        <section
                            aria-label="Order in progress"
                            className="flex flex-col gap-3 rounded-3xl border-2 border-ember-flame bg-white p-5"
                        >
                            <div className="flex items-center justify-between gap-2.5">
                                <span className="font-bold">
                                    Order in progress
                                </span>
                                <StatusPill
                                    status={liveOrder.status}
                                    label={liveOrder.statusLabel}
                                />
                            </div>
                            <div className="flex items-center gap-3">
                                <Thumb src={liveOrder.image} />
                                <div className="flex min-w-0 flex-col gap-0.5">
                                    <span className="text-sm font-bold">
                                        {liveOrder.number} ·{' '}
                                        {money(liveOrder.total)}
                                    </span>
                                    <span className="truncate text-[13px] text-ember-text">
                                        {liveOrder.summary}
                                    </span>
                                </div>
                            </div>
                            <Link
                                href={showOrder(liveOrder.number)}
                                className="mt-auto flex h-12 items-center justify-center rounded-full bg-ember-flame font-bold text-ember-charcoal"
                            >
                                Track order
                            </Link>
                        </section>
                    )}
                </div>
            )}

            <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))] gap-3">
                <Tile
                    title="Orders"
                    detail={`${orderCount} ${orderCount === 1 ? 'order' : 'orders'}`}
                    onClick={() => go('orders')}
                />
                <Tile
                    title="Favorites"
                    detail={`${favorites.length} saved ${favorites.length === 1 ? 'dish' : 'dishes'}`}
                    onClick={() => go('favorites')}
                />
                <Tile
                    title="Default address"
                    detail={
                        defaultAddress
                            ? `${defaultAddress.label ? `${defaultAddress.label} · ` : ''}${defaultAddress.line1}`
                            : 'Add one for faster checkout'
                    }
                    onClick={() => go('addresses')}
                />
                {cardsEnabled && (
                    <Tile
                        title="Default payment"
                        detail={defaultCard ?? 'Cash on delivery'}
                        onClick={() => go('payments')}
                    />
                )}
                <Tile
                    title="Next booking"
                    detail={
                        nextBooking
                            ? `${nextBooking.when} · ${nextBooking.partySize} guests`
                            : 'No table booked'
                    }
                    onClick={() => go('bookings')}
                />
            </div>

            {upcomingOrders.length > 0 && (
                <Panel
                    title="Upcoming orders"
                    action={{ label: '+ Schedule an order', href: menu().url }}
                >
                    <ul className="flex flex-col gap-3">
                        {upcomingOrders.map((o) => (
                            <OrderRow key={o.number} order={o} upcoming />
                        ))}
                    </ul>
                </Panel>
            )}

            <Panel
                big
                title="Recent orders"
                action={
                    pastOrders.length > 0
                        ? { label: 'See all', onClick: () => go('orders') }
                        : undefined
                }
            >
                {pastOrders.length === 0 ? (
                    <Empty
                        text="No orders yet. Your first one is a few taps away."
                        cta={{ label: 'Browse the menu', href: menu().url }}
                    />
                ) : (
                    <ul className="flex flex-col gap-3">
                        {pastOrders.slice(0, 3).map((o) => (
                            <li
                                key={o.number}
                                className="flex flex-wrap items-center gap-3.5 rounded-[20px] border border-ember-line bg-white p-4"
                            >
                                <Thumb src={o.image} size="lg" />
                                <Link
                                    href={showOrder(o.number)}
                                    className="flex min-w-0 flex-1 flex-col"
                                >
                                    <span className="font-bold">{o.date}</span>
                                    <span className="truncate text-sm text-ember-text">
                                        {o.itemCount}{' '}
                                        {o.itemCount === 1 ? 'item' : 'items'} ·{' '}
                                        {money(o.total)} · {o.fulfilment}
                                    </span>
                                </Link>
                                <StatusPill
                                    status={o.status}
                                    label={o.statusLabel}
                                />
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
        </div>
    );
}

/* ---------- Orders ---------- */

function Orders({ upcomingOrders, pastOrders }: Props) {
    return (
        <div className="flex flex-col gap-8">
            <h2 className="font-display text-[28px] font-semibold">
                Your orders
            </h2>
            <Panel
                title="Upcoming orders"
                action={{ label: '+ Schedule an order', href: menu().url }}
            >
                {upcomingOrders.length === 0 ? (
                    <p className="text-sm text-ember-text">
                        No upcoming orders. Plan ahead for lunch, a party or the
                        office.
                    </p>
                ) : (
                    <ul className="flex flex-col gap-3">
                        {upcomingOrders.map((o) => (
                            <OrderRow key={o.number} order={o} upcoming />
                        ))}
                    </ul>
                )}
            </Panel>
            <Panel title="Past orders">
                {pastOrders.length === 0 ? (
                    <Empty
                        text="No orders yet."
                        cta={{ label: 'Browse the menu', href: menu().url }}
                    />
                ) : (
                    <ul className="flex flex-col gap-3">
                        {pastOrders.map((o) => (
                            <OrderRow
                                key={o.number}
                                order={o}
                                reorder={o.reorder}
                            />
                        ))}
                    </ul>
                )}
            </Panel>
        </div>
    );
}

function OrderRow({
    order,
    upcoming = false,
    reorder,
}: {
    order: OrderSummary;
    upcoming?: boolean;
    reorder?: ReorderLine[] | null;
}) {
    const cart = useCart();
    const { errors } = usePage().props;
    const [open, setOpen] = useState(false);
    const [asking, setAsking] = useState(false);
    const [added, setAdded] = useState(false);

    const doReorder = () => {
        reorder?.forEach((line) => cart.add(line));
        setAdded(true);
    };

    return (
        <li
            className={cn(
                'flex flex-col gap-3 bg-white',
                upcoming
                    ? 'rounded-[20px] border-2 border-ember-gold p-4'
                    : 'rounded-[22px] border border-ember-line p-[18px]',
            )}
        >
            <div className="flex flex-wrap items-center gap-3.5">
                <Thumb src={order.image} size={upcoming ? 'md' : 'xl'} />
                <div className="flex min-w-[170px] flex-1 flex-col gap-0.5">
                    <div className="flex flex-wrap items-center gap-2">
                        {upcoming && (
                            <span className="rounded-full bg-[#FBEBD0] px-2.5 py-1 text-xs font-bold text-[#7A4B06]">
                                Scheduled
                            </span>
                        )}
                        <span
                            className={cn(
                                'font-bold',
                                upcoming ? 'text-[15px]' : 'text-base',
                            )}
                        >
                            {order.date}
                        </span>
                        {!upcoming && (
                            <StatusPill
                                status={order.status}
                                label={order.statusLabel}
                            />
                        )}
                    </div>
                    <span className="text-[13px] text-ember-caption">
                        {upcoming
                            ? `${order.fulfilment} · ${order.itemCount} ${order.itemCount === 1 ? 'item' : 'items'} · ${money(order.total)}`
                            : `Order ${order.number} · ${order.fulfilment}`}
                    </span>
                    {!upcoming && (
                        <span className="text-sm leading-snug text-ember-text">
                            {order.summary}
                        </span>
                    )}
                </div>
                {!upcoming && (
                    <span className="font-display text-[22px] font-semibold">
                        {money(order.total)}
                    </span>
                )}
            </div>

            {open && (
                <ul className="flex flex-col gap-1.5 rounded-[14px] bg-ember-cream px-4 py-3.5 text-sm">
                    {order.items.map((i, n) => (
                        <li key={n} className="flex justify-between gap-3">
                            <span>
                                {i.quantity} × {i.name}
                                {i.choices && (
                                    <span className="block text-xs text-ember-caption">
                                        {i.choices}
                                    </span>
                                )}
                            </span>
                            <span>{money(i.lineTotal)}</span>
                        </li>
                    ))}
                    <li className="flex justify-between gap-3 border-t border-dashed border-[#DCCFBD] pt-1.5 font-bold">
                        <span>Total</span>
                        <span>{money(order.total)}</span>
                    </li>
                </ul>
            )}

            {asking ? (
                <div
                    role="alertdialog"
                    aria-label="Cancel scheduled order"
                    className="flex flex-col gap-2.5 rounded-2xl border-2 border-ember-danger p-3.5"
                >
                    <span className="text-sm font-bold text-[#7A1F15]">
                        Cancel order {order.number}? You’ll get a full refund.
                    </span>
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => setAsking(false)}
                            className="h-10 cursor-pointer rounded-full bg-ember-charcoal px-4 text-sm font-bold text-ember-cream"
                        >
                            Keep it
                        </button>
                        <button
                            type="button"
                            onClick={() =>
                                router.post(
                                    cancelOrder.url(order.number),
                                    {},
                                    {
                                        preserveScroll: true,
                                        onFinish: () => setAsking(false),
                                    },
                                )
                            }
                            className="h-10 cursor-pointer rounded-full border-[1.5px] border-ember-danger px-4 text-sm font-bold text-ember-danger"
                        >
                            Yes, cancel it
                        </button>
                    </div>
                </div>
            ) : (
                <div className="flex flex-wrap items-center gap-2">
                    {upcoming ? (
                        <>
                            <Link
                                href={showOrder(order.number)}
                                className="flex h-[42px] items-center rounded-full bg-ember-charcoal px-4 text-sm font-bold text-ember-cream"
                            >
                                View
                            </Link>
                            <button
                                type="button"
                                aria-expanded={open}
                                onClick={() => setOpen(!open)}
                                className="h-[42px] cursor-pointer rounded-full border-[1.5px] border-[#DCCFBD] px-4 text-sm font-bold"
                            >
                                {open ? 'Hide items' : 'Items'}
                            </button>
                            {order.canCancel && (
                                <button
                                    type="button"
                                    onClick={() => setAsking(true)}
                                    className="h-[42px] cursor-pointer px-3.5 text-sm font-bold text-[#8F3212]"
                                >
                                    Cancel
                                </button>
                            )}
                        </>
                    ) : (
                        <>
                            {LIVE.includes(order.status) && (
                                <Link
                                    href={showOrder(order.number)}
                                    className="flex h-11 items-center rounded-full bg-ember-flame px-[18px] text-sm font-bold text-ember-charcoal"
                                >
                                    Track order
                                </Link>
                            )}
                            {reorder && (
                                <button
                                    type="button"
                                    onClick={doReorder}
                                    className="h-11 cursor-pointer rounded-full bg-ember-charcoal px-[18px] text-sm font-bold text-ember-cream"
                                >
                                    Reorder
                                </button>
                            )}
                            <button
                                type="button"
                                aria-expanded={open}
                                onClick={() => setOpen(!open)}
                                className="h-11 cursor-pointer rounded-full border-[1.5px] border-[#DCCFBD] bg-white px-[18px] text-sm font-bold"
                            >
                                {open ? 'Hide items' : 'View items'}
                            </button>
                            {!LIVE.includes(order.status) && (
                                <Link
                                    href={showOrder(order.number)}
                                    className="flex h-11 items-center px-2 text-sm font-bold text-ember-link"
                                >
                                    Receipt
                                </Link>
                            )}
                        </>
                    )}
                </div>
            )}

            {added && (
                <div
                    role="status"
                    className="flex flex-wrap items-center justify-between gap-2.5 rounded-[14px] bg-[#E3F0D8] px-3.5 py-3 text-sm font-bold text-ember-success"
                >
                    <span>
                        Added to your bag. Same options as last time, at today’s
                        prices.
                    </span>
                    <Link href={checkout()} className="font-bold">
                        Go to checkout →
                    </Link>
                </div>
            )}
            {!upcoming && reorder === null && (
                <span className="text-xs text-ember-caption">
                    Some dishes in this order aren’t available right now.
                </span>
            )}
            {typeof errors?.order === 'string' &&
                asking === false &&
                upcoming && (
                    <span className="text-xs text-ember-danger">
                        {errors.order}
                    </span>
                )}
        </li>
    );
}

/* ---------- Bookings ---------- */

function Bookings({ bookings }: Props) {
    const row = (b: Booking) => (
        <li key={b.reference}>
            <Link
                href={showBooking(b.reference)}
                className="flex items-center gap-3.5 rounded-[20px] border border-ember-line bg-white p-4 hover:border-ember-charcoal"
            >
                <span
                    aria-hidden="true"
                    className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-ember-sand text-ember-link"
                >
                    <CalendarDays className="size-5" />
                </span>
                <span className="flex min-w-0 flex-1 flex-col">
                    <span className="font-bold">{b.when}</span>
                    <span className="text-sm text-ember-text">
                        {b.partySize} {b.partySize === 1 ? 'guest' : 'guests'} ·{' '}
                        {b.seating} · {b.reference}
                    </span>
                </span>
                <StatusPill status={b.status} label={b.statusLabel} />
            </Link>
        </li>
    );

    return (
        <div className="flex flex-col gap-8">
            <h2 className="font-display text-[28px] font-semibold">
                Your bookings
            </h2>
            <Panel
                title="Upcoming"
                action={{ label: '+ Book a table', href: bookTable().url }}
            >
                {bookings.upcoming.length === 0 ? (
                    <Empty
                        text="No tables booked."
                        cta={{ label: 'Book a table', href: bookTable().url }}
                    />
                ) : (
                    <ul className="flex flex-col gap-3">
                        {bookings.upcoming.map(row)}
                    </ul>
                )}
            </Panel>
            {bookings.past.length > 0 && (
                <Panel title="Past and cancelled">
                    <ul className="flex flex-col gap-3">
                        {bookings.past.map(row)}
                    </ul>
                </Panel>
            )}
        </div>
    );
}

/* ---------- Payment methods ---------- */

function PaymentMethods({ cards }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [busy, setBusy] = useState<string | null>(null);

    const act = (id: string, remove: boolean) => {
        if (
            remove &&
            !window.confirm(
                'Remove this card? You can save it again next time you pay.',
            )
        ) {
            return;
        }

        setBusy(id);
        const options = { preserveScroll: true, onFinish: () => setBusy(null) };

        if (remove) {
            router.delete(destroyCard.url(id), options);
        } else {
            router.post(makeDefaultCard.url(id), {}, options);
        }
    };

    return (
        <div className="flex flex-col gap-6">
            <h2 className="font-display text-[28px] font-semibold">
                Payment methods
            </h2>
            {errors.cards && (
                <p
                    role="alert"
                    className="rounded-[14px] bg-[#FBE3D6] px-3.5 py-3 text-sm font-bold text-[#7A1F15]"
                >
                    {errors.cards}
                </p>
            )}
            {cards === null ? (
                <Empty text="We couldn’t load your saved cards just now. Please try again in a minute." />
            ) : cards.length === 0 ? (
                <Empty
                    text="No saved cards. When you pay by card, tick “Save” to use it again next time."
                    cta={{ label: 'Start an order', href: menu().url }}
                />
            ) : (
                <div className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,280px),1fr))] gap-4">
                    {cards.map((c) => (
                        <div key={c.id} className="flex flex-col gap-2.5">
                            <div
                                className={cn(
                                    'flex min-h-[150px] flex-col justify-between rounded-[22px] p-[22px]',
                                    c.brand === 'Visa'
                                        ? 'bg-ember-charcoal text-ember-cream'
                                        : 'bg-ember-flame text-ember-charcoal',
                                )}
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-lg font-bold">
                                        {c.brand}
                                    </span>
                                    {c.default && (
                                        <span className="rounded-full bg-ember-cream px-2.5 py-1 text-[11px] font-bold text-ember-charcoal">
                                            Default
                                        </span>
                                    )}
                                </div>
                                <span className="text-xl tracking-[3px]">
                                    •••• {c.last4}
                                </span>
                                <span className="text-[13px] opacity-85">
                                    Expires {c.expires}
                                </span>
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                                {!c.default && (
                                    <button
                                        type="button"
                                        disabled={busy !== null}
                                        onClick={() => act(c.id, false)}
                                        className="h-10 cursor-pointer rounded-full border-[1.5px] border-[#DCCFBD] bg-white px-3.5 text-[13px] font-bold disabled:opacity-60"
                                    >
                                        Make default
                                    </button>
                                )}
                                <button
                                    type="button"
                                    disabled={busy !== null}
                                    onClick={() => act(c.id, true)}
                                    aria-label={`Remove ${c.brand} ending ${c.last4}`}
                                    className="h-10 cursor-pointer rounded-full px-3.5 text-[13px] font-bold text-[#8F3212] disabled:opacity-60"
                                >
                                    Remove
                                </button>
                            </div>
                        </div>
                    ))}
                </div>
            )}
            <p className="text-[13px] text-ember-caption">
                Card details are stored securely by our payment provider,
                Stripe. We never see your full card number.
            </p>
        </div>
    );
}

/* ---------- Favorites ---------- */

function Favorites({ favorites }: Props) {
    return (
        <div className="flex flex-col gap-6">
            <h2 className="font-display text-[28px] font-semibold">
                Favorites
            </h2>
            {favorites.length === 0 ? (
                <Empty
                    text="Save dishes you love with the heart on the menu, and find them here."
                    cta={{ label: 'Browse the menu', href: menu().url }}
                />
            ) : (
                <div className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,230px),1fr))] gap-4">
                    {favorites.map((f) => (
                        <article
                            key={f.slug}
                            className="eh-dish flex flex-col gap-2.5 rounded-[22px] border border-ember-line bg-white p-2.5"
                        >
                            <div className="relative h-[150px] overflow-hidden rounded-2xl bg-ember-sand">
                                {f.image ? (
                                    <img
                                        src={f.image}
                                        alt={f.name}
                                        loading="lazy"
                                        className="size-full object-cover"
                                    />
                                ) : (
                                    <AppLogoIcon className="absolute inset-0 m-auto size-10 text-ember-link" />
                                )}
                                <button
                                    type="button"
                                    onClick={() =>
                                        router.delete(unfavourite.url(f.slug), {
                                            preserveScroll: true,
                                        })
                                    }
                                    aria-label={`Remove ${f.name} from favorites`}
                                    className="absolute top-2.5 right-2.5 flex size-10 cursor-pointer items-center justify-center rounded-full bg-ember-cream"
                                >
                                    <Heart
                                        className="size-5 fill-ember-flame text-ember-flame"
                                        aria-hidden="true"
                                    />
                                </button>
                            </div>
                            <div className="flex flex-col gap-2 px-1.5 pb-1.5">
                                <span className="font-display text-lg leading-tight font-semibold">
                                    {f.name}
                                </span>
                                <div className="flex items-center justify-between">
                                    <span className="font-bold text-ember-link">
                                        {money(f.price)}
                                    </span>
                                    {f.available ? (
                                        <Link
                                            href={dishHref(f.slug)}
                                            className="flex h-10 items-center rounded-full bg-ember-charcoal px-3.5 text-[13px] font-bold text-ember-cream"
                                        >
                                            Order
                                        </Link>
                                    ) : (
                                        <span className="text-sm font-bold text-ember-caption">
                                            Not available today
                                        </span>
                                    )}
                                </div>
                            </div>
                        </article>
                    ))}
                </div>
            )}
        </div>
    );
}

/* ---------- Addresses ---------- */

function Addresses({ addresses, map }: Props) {
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [adding, setAdding] = useState(addresses.length === 0);
    const empty = {
        label: '',
        line1: '',
        line2: '',
        city: '',
        postcode: '',
        instructions: '',
        latitude: null as number | null,
        longitude: null as number | null,
    };
    const [form, setForm] = useState(empty);
    const [busy, setBusy] = useState(false);

    const save = (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        router.post(storeAddress.url(), form, {
            preserveScroll: true,
            onSuccess: () => {
                setAdding(false);
                setForm(empty);
            },
            onFinish: () => setBusy(false),
        });
    };

    const set =
        (
            key:
                | 'label'
                | 'line1'
                | 'line2'
                | 'city'
                | 'postcode'
                | 'instructions',
        ) =>
        (e: { target: { value: string } }) =>
            setForm({ ...form, [key]: e.target.value });

    return (
        <div className="flex flex-col gap-6">
            <div className="flex items-center justify-between gap-3">
                <h2 className="font-display text-[28px] font-semibold">
                    Addresses
                </h2>
                {!adding && (
                    <button
                        type="button"
                        onClick={() => setAdding(true)}
                        className="h-11 cursor-pointer rounded-full bg-ember-flame px-[18px] text-sm font-bold text-ember-charcoal"
                    >
                        + Add address
                    </button>
                )}
            </div>

            {adding && (
                <form
                    onSubmit={save}
                    className="grid items-end gap-3 rounded-[22px] border-2 border-ember-flame bg-white p-5 sm:grid-cols-6"
                >
                    <span className="font-bold sm:col-span-6">New address</span>
                    {map && (
                        <LocationPicker
                            map={map}
                            error={errors['latitude']}
                            value={
                                form.latitude !== null &&
                                form.longitude !== null
                                    ? {
                                          lat: form.latitude,
                                          lng: form.longitude,
                                      }
                                    : null
                            }
                            onPick={(spot, found) =>
                                setForm((f) => ({
                                    ...f,
                                    latitude: spot.lat,
                                    longitude: spot.lng,
                                    line1: found?.line1 ?? f.line1,
                                    city: found?.city ?? f.city,
                                    postcode: found?.postcode ?? f.postcode,
                                }))
                            }
                            onClear={() =>
                                setForm((f) => ({
                                    ...f,
                                    latitude: null,
                                    longitude: null,
                                }))
                            }
                        />
                    )}
                    <Input
                        label="Name (optional)"
                        className="sm:col-span-2"
                        value={form.label}
                        onChange={set('label')}
                        placeholder="Home, Work"
                    />
                    <label className="flex flex-col gap-1.5 text-sm font-medium sm:col-span-4">
                        Street address
                        <AddressSuggest
                            enabled={!!map?.suggest}
                            autoComplete={map?.suggest ? 'off' : 'address-line1'}
                            value={form.line1}
                            onChange={(line1) => setForm((f) => ({ ...f, line1 }))}
                            onPick={(s) =>
                                setForm((f) => ({
                                    ...f,
                                    line1: s.line1 ?? f.line1,
                                    city: s.city ?? f.city,
                                    postcode: s.postcode ?? f.postcode,
                                    latitude: s.lat,
                                    longitude: s.lng,
                                }))
                            }
                            placeholder={map?.suggest ? 'Start typing the address' : region().streetExample}
                            invalid={!!errors['line1']}
                            className={cn(
                                'h-12 w-full rounded-[14px] border-[1.5px] bg-white px-3.5 text-base',
                                errors['line1'] ? 'border-ember-danger' : 'border-[#D9CCB9]',
                            )}
                        />
                        {errors['line1'] && (
                            <span className="text-[13px] text-ember-danger">{errors['line1']}</span>
                        )}
                    </label>
                    <Input
                        label="Flat or floor (optional)"
                        className="sm:col-span-2"
                        value={form.line2}
                        onChange={set('line2')}
                        autoComplete="address-line2"
                    />
                    <Input
                        label={region().city}
                        className="sm:col-span-2"
                        value={form.city}
                        onChange={set('city')}
                        autoComplete="address-level2"
                        error={errors['city']}
                    />
                    <Input
                        label={region().postcode}
                        className="sm:col-span-2"
                        value={form.postcode}
                        onChange={set('postcode')}
                        autoComplete="postal-code"
                        error={errors['postcode']}
                    />
                    <Input
                        label="Note for the rider (optional)"
                        className="sm:col-span-6"
                        value={form.instructions}
                        onChange={set('instructions')}
                        placeholder="Gate code, buzzer, which door"
                    />
                    <div className="flex gap-2 sm:col-span-6">
                        <button
                            type="submit"
                            disabled={busy}
                            className="h-12 cursor-pointer rounded-full bg-ember-flame px-6 font-bold text-ember-charcoal disabled:opacity-60"
                        >
                            {busy ? 'Saving…' : 'Save address'}
                        </button>
                        {addresses.length > 0 && (
                            <button
                                type="button"
                                onClick={() => setAdding(false)}
                                className="h-12 cursor-pointer rounded-full border-[1.5px] border-[#DCCFBD] bg-white px-[22px] font-bold"
                            >
                                Cancel
                            </button>
                        )}
                    </div>
                </form>
            )}

            {addresses.length === 0 && !adding && (
                <Empty text="Add an address for faster checkout." />
            )}

            <ul className="flex flex-col gap-3">
                {addresses.map((a) => (
                    <li
                        key={a.id}
                        className="flex flex-wrap items-start gap-3.5 rounded-[20px] border border-ember-line bg-white p-[18px]"
                    >
                        <span
                            aria-hidden="true"
                            className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-[#FBE3D6] text-ember-link"
                        >
                            <MapPin className="size-5" />
                        </span>
                        <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                            <div className="flex items-center gap-2">
                                <span className="text-base font-bold">
                                    {a.label || a.line1}
                                </span>
                                {a.isDefault && (
                                    <span className="rounded-full bg-ember-charcoal px-2.5 py-1 text-[11px] font-bold text-ember-gold">
                                        Default
                                    </span>
                                )}
                            </div>
                            <span className="text-sm text-ember-text">
                                {[a.line1, a.line2].filter(Boolean).join(', ')}
                            </span>
                            <span className="text-sm text-ember-text">
                                {a.city} {a.postcode}
                            </span>
                            {a.instructions && (
                                <span className="text-[13px] text-ember-caption">
                                    Note: {a.instructions}
                                </span>
                            )}
                        </div>
                        <div className="flex flex-wrap items-center gap-1.5">
                            {!a.isDefault && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        router.post(
                                            makeDefaultAddress.url(a.id),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                    className="h-10 cursor-pointer rounded-full border-[1.5px] border-[#DCCFBD] bg-white px-3.5 text-[13px] font-bold"
                                >
                                    Make default
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={() =>
                                    router.delete(destroyAddress.url(a.id), {
                                        preserveScroll: true,
                                    })
                                }
                                aria-label={`Remove ${a.label || a.line1}`}
                                className="h-10 cursor-pointer rounded-full px-3.5 text-[13px] font-bold text-[#8F3212]"
                            >
                                Remove
                            </button>
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
}

/* ---------- Profile ---------- */

function Profile({ profile, club, security }: Props) {
    const page = usePage();
    const errors = page.props.errors as Record<string, string>;
    const [form, setForm] = useState({
        first_name: profile.firstName,
        last_name: profile.lastName,
        email: profile.email,
        phone: profile.phone ?? '',
        birth_month: (profile.birthday
            ? Number(profile.birthday.slice(0, 2))
            : '') as BirthdayPart,
        birth_day: (profile.birthday
            ? Number(profile.birthday.slice(3))
            : '') as BirthdayPart,
    });
    const [busy, setBusy] = useState(false);
    const [saved, setSaved] = useState(false);

    const save = (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setSaved(false);
        router.patch(updateProfile.url(), form, {
            preserveScroll: true,
            onSuccess: () => setSaved(true),
            onFinish: () => setBusy(false),
        });
    };

    const set =
        (key: keyof typeof form) => (e: { target: { value: string } }) =>
            setForm({ ...form, [key]: e.target.value });

    return (
        <div className="flex flex-col gap-6">
            <h2 className="font-display text-[28px] font-semibold">
                Profile and settings
            </h2>

            <form
                onSubmit={save}
                aria-label="Personal details"
                className="flex flex-col gap-3.5 rounded-[22px] border border-ember-line bg-white p-[22px]"
            >
                <span className="text-[17px] font-bold">Personal details</span>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Input
                        label="First name"
                        value={form.first_name}
                        onChange={set('first_name')}
                        autoComplete="given-name"
                        error={errors['first_name']}
                    />
                    <Input
                        label="Last name"
                        value={form.last_name}
                        onChange={set('last_name')}
                        autoComplete="family-name"
                        error={errors['last_name']}
                    />
                    <Input
                        label="Email"
                        type="email"
                        value={form.email}
                        onChange={set('email')}
                        autoComplete="email"
                        error={errors['email']}
                    />
                    <Input
                        label="Phone"
                        type="tel"
                        value={form.phone}
                        onChange={set('phone')}
                        autoComplete="tel"
                        error={errors['phone']}
                    />
                </div>
                {(club || profile.birthday) && (
                    <BirthdayFields
                        error={errors['birthday']}
                        className="h-12 min-w-0 rounded-[14px] border-[1.5px] border-[#D9CCB9] bg-white px-3 text-[15px]"
                        month={form.birth_month}
                        day={form.birth_day}
                        onChange={(birth_month, birth_day) =>
                            setForm({ ...form, birth_month, birth_day })
                        }
                    />
                )}
                {!profile.emailVerified && (
                    <p className="text-sm text-ember-text">
                        Your email isn’t verified yet. Check your inbox for the
                        link.
                    </p>
                )}
                <div className="flex items-center gap-3">
                    <button
                        type="submit"
                        disabled={busy}
                        className="h-12 cursor-pointer rounded-full bg-ember-flame px-6 font-bold text-ember-charcoal disabled:opacity-60"
                    >
                        {busy ? 'Saving…' : 'Save changes'}
                    </button>
                    {saved && (
                        <span
                            role="status"
                            className="text-sm font-bold text-ember-success"
                        >
                            Saved
                        </span>
                    )}
                </div>
            </form>

            <SecuritySection security={security} />

            <div className="flex flex-wrap items-center gap-2.5">
                <DeleteAccount points={club?.points ?? null} />
            </div>
        </div>
    );
}

/* ---------- Small pieces ---------- */

function Panel({
    title,
    action,
    big = false,
    children,
}: {
    title: string;
    action?: { label: string; href?: string; onClick?: () => void };
    /** A top-level heading (24px) rather than a section of a tab (22px). */
    big?: boolean;
    children: ReactNode;
}) {
    const Heading = big ? 'h2' : 'h3';

    return (
        <section className="flex flex-col gap-2.5">
            <div className="flex items-baseline justify-between gap-2.5">
                <Heading
                    className={cn(
                        'font-display font-semibold',
                        big ? 'text-2xl' : 'text-[22px]',
                    )}
                >
                    {title}
                </Heading>
                {action &&
                    (action.href ? (
                        <Link
                            href={action.href}
                            className="text-sm font-bold text-ember-link"
                        >
                            {action.label}
                        </Link>
                    ) : (
                        <button
                            type="button"
                            onClick={action.onClick}
                            className="cursor-pointer text-sm font-bold text-ember-link"
                        >
                            {action.label}
                        </button>
                    ))}
            </div>
            {children}
        </section>
    );
}

function Tile({
    title,
    detail,
    onClick,
}: {
    title: string;
    detail: string;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="flex min-w-0 cursor-pointer flex-col gap-1 rounded-[20px] border border-ember-line bg-white p-[18px] text-left hover:border-ember-charcoal"
        >
            <span className="text-[13px] text-ember-caption">{title}</span>
            <span className="truncate text-[15px] font-bold">{detail}</span>
        </button>
    );
}

function Thumb({
    src,
    size = 'md',
}: {
    src: string | null;
    size?: 'md' | 'lg' | 'xl';
}) {
    const box = {
        md: 'size-14 rounded-[14px]',
        lg: 'size-16 rounded-[14px]',
        xl: 'size-[72px] rounded-2xl',
    }[size];

    return src ? (
        <img src={src} alt="" className={cn(box, 'shrink-0 object-cover')} />
    ) : (
        <span
            aria-hidden="true"
            className={cn(
                box,
                'flex shrink-0 items-center justify-center bg-ember-sand',
            )}
        >
            <AppLogoIcon className="size-6 text-ember-link" />
        </span>
    );
}

/** Orders still on their way: shown with "Track order". */
const LIVE = ['received', 'preparing', 'ready', 'out_for_delivery'];

/** In progress: orange. Done: green. Cancelled or missed: red. */
function StatusPill({ status, label }: { status: string; label: string }) {
    const tone =
        status === 'cancelled' || status === 'no_show'
            ? 'bg-[#FBE3D6] text-[#7A1F15]'
            : LIVE.includes(status) || status === 'confirmed'
              ? 'bg-[#FBE3D6] text-[#8F3212]'
              : 'bg-[#E3F0D8] text-ember-success';

    return (
        <span
            className={cn(
                'rounded-full px-[11px] py-[5px] text-xs font-bold whitespace-nowrap',
                tone,
            )}
        >
            {label}
        </span>
    );
}

function Empty({
    text,
    cta,
}: {
    text: string;
    cta?: { label: string; href: string };
}) {
    return (
        <div className="flex flex-col items-center gap-3 rounded-[20px] border-[1.5px] border-dashed border-[#DCCFBD] p-6 text-center">
            <p className="text-ember-text">{text}</p>
            {cta && (
                <Link
                    href={cta.href}
                    className="rounded-full bg-ember-flame px-5 py-3 text-sm font-bold text-ember-charcoal"
                >
                    {cta.label}
                </Link>
            )}
        </div>
    );
}

function Input({
    label,
    error,
    className,
    ...props
}: { label: string; error?: string; className?: string } & Omit<
    ComponentProps<'input'>,
    'className'
>) {
    return (
        <label
            className={cn(
                'flex flex-col gap-1.5 text-sm font-medium',
                className,
            )}
        >
            {label}
            <input
                {...props}
                aria-invalid={!!error}
                className={cn(
                    'h-12 rounded-[14px] border-[1.5px] bg-white px-3.5 text-base',
                    error ? 'border-ember-danger' : 'border-[#D9CCB9]',
                )}
            />
            {error && (
                <span className="text-[13px] text-ember-danger">{error}</span>
            )}
        </label>
    );
}
