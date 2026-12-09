import { Head, Link, usePage } from '@inertiajs/react';
import {
    Bell,
    BellOff,
    BellRing,
    CalendarDays,
    LayoutGrid,
    ListChecks,
    ShoppingBag,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { useInitials } from '@/hooks/use-initials';
import { useNewOrderAlert } from '@/hooks/use-new-order-alert';
import type { SoundState } from '@/hooks/use-new-order-alert';
import { money } from '@/lib/menu';
import { cn } from '@/lib/utils';
import {
    availability,
    kitchen,
    orders,
    today as todayRoute,
} from '@/routes/staff';

export type StaffToday = {
    date: string;
    completed: number;
    revenue: number;
    scheduledWaiting: number;
    /** Numbers of the orders to accept now. */
    waiting: string[];
    /** Orders being cooked. */
    cooking: number;
    online: { status: 'open' | 'busy' | 'paused'; extraMinutes: number };
};

type NavItem = {
    key: string;
    label: string;
    href: string;
    icon: ReactNode;
    badge?: number;
    external?: boolean;
};

/**
 * Frame for the staff screens (tablet-first): an icon rail on the left and a header with
 * today's numbers and a clock. Sections that aren't built as staff screens yet link to the admin.
 */
export function StaffShell({
    current,
    title,
    today,
    canManageOrders = true,
    children,
}: {
    current: 'kitchen' | 'orders' | 'today' | 'availability';
    title: string;
    today: StaffToday;
    /** Kitchen-only staff don't see the orders board. */
    canManageOrders?: boolean;
    children: ReactNode;
}) {
    const { auth } = usePage().props;
    const getInitials = useInitials();
    const clock = useClock();
    // Kitchen-only staff can’t accept orders, so they aren’t rung.
    const alert = useNewOrderAlert(today.waiting, canManageOrders);
    const count = canManageOrders ? today.waiting.length : 0;

    const nav: NavItem[] = [
        ...(canManageOrders
            ? [
                  {
                      key: 'orders',
                      label: 'Orders',
                      href: orders().url,
                      icon: <ShoppingBag className="size-6" />,
                      badge: today.waiting.length,
                  },
              ]
            : []),
        {
            key: 'kitchen',
            label: 'Kitchen',
            href: kitchen().url,
            icon: <AppLogoIcon className="size-6" />,
            badge: today.cooking,
        },
        {
            key: 'availability',
            label: 'Menu & slots',
            href: availability().url,
            icon: <ListChecks className="size-6" />,
        },
        ...(canManageOrders
            ? [
                  {
                      key: 'today',
                      label: 'Today',
                      href: todayRoute().url,
                      icon: <CalendarDays className="size-6" />,
                      badge: today.scheduledWaiting,
                  },
              ]
            : []),
        {
            key: 'admin',
            label: 'Admin',
            href: '/admin',
            icon: <LayoutGrid className="size-6" />,
            external: true,
        },
    ];

    return (
        <>
            <Head title={count > 0 ? `(${count}) ${title}` : title} />
            <div className="flex h-screen overflow-hidden bg-ember-cream font-sans text-ember-charcoal">
                <nav
                    aria-label="Staff sections"
                    className="flex w-[104px] shrink-0 flex-col items-center gap-2.5 bg-ember-charcoal py-[18px]"
                >
                    <span
                        aria-hidden="true"
                        className="mb-3.5 flex size-[52px] items-center justify-center rounded-2xl bg-[#2B2622]"
                    >
                        <AppLogoIcon className="size-7 text-ember-flame" />
                    </span>
                    {nav.map((item) => {
                        const on = item.key === current;
                        const className = cn(
                            'relative flex min-h-[72px] w-[76px] flex-col items-center justify-center gap-1.5 rounded-2xl px-2 py-2 text-center text-xs leading-tight font-bold',
                            on
                                ? 'bg-ember-flame text-ember-charcoal'
                                : 'text-[#CFC4B4] hover:bg-[#2B2622] hover:text-ember-cream',
                        );
                        const inner = (
                            <>
                                <span aria-hidden="true">{item.icon}</span>
                                {item.label}
                                {!!item.badge && (
                                    <span
                                        className={cn(
                                            'absolute top-1.5 right-2 flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-[11px]',
                                            on
                                                ? 'bg-ember-charcoal text-ember-cream'
                                                : 'bg-ember-flame text-ember-charcoal',
                                        )}
                                    >
                                        {item.badge}
                                    </span>
                                )}
                            </>
                        );

                        // The admin panel isn't an Inertia app, so those links do a full page load.
                        return item.external ? (
                            <a
                                key={item.key}
                                href={item.href}
                                className={className}
                            >
                                {inner}
                            </a>
                        ) : (
                            <Link
                                key={item.key}
                                href={item.href}
                                aria-current={on ? 'page' : undefined}
                                className={className}
                            >
                                {inner}
                            </Link>
                        );
                    })}
                    {auth.user && (
                        <span className="mt-auto flex flex-col items-center gap-1.5 text-[11px] font-bold text-[#CFC4B4]">
                            <span
                                aria-hidden="true"
                                className="flex size-10 items-center justify-center rounded-full bg-ember-gold text-sm text-ember-charcoal"
                            >
                                {getInitials(auth.user.name)}
                            </span>
                            {auth.user.name.split(' ')[0]}
                        </span>
                    )}
                </nav>

                <div className="flex min-w-0 flex-1 flex-col">
                    <header className="flex h-[76px] shrink-0 items-center justify-between gap-4 border-b border-ember-line bg-white px-6">
                        <div className="flex items-baseline gap-3.5">
                            <h1 className="font-display text-[28px] font-semibold">
                                {title}
                            </h1>
                            <span className="text-sm text-ember-caption">
                                {today.date}
                            </span>
                        </div>
                        <div className="flex items-center gap-3.5">
                            <span className="hidden text-sm text-ember-text sm:inline">
                                Today:{' '}
                                <strong className="text-ember-charcoal">
                                    {today.completed}{' '}
                                    {today.completed === 1 ? 'order' : 'orders'}{' '}
                                    · {money(today.revenue)}
                                </strong>
                            </span>
                            {canManageOrders && (
                                <SoundButton
                                    sound={alert.sound}
                                    onClick={alert.toggle}
                                />
                            )}
                            <OnlineStatus online={today.online} />
                            <span
                                className="min-w-24 text-right font-display text-2xl font-semibold"
                                aria-label={`Time ${clock}`}
                            >
                                {clock}
                            </span>
                        </div>
                    </header>
                    {today.online.status === 'paused' && (
                        <div
                            role="status"
                            className="shrink-0 bg-ember-danger px-6 py-2.5 text-sm font-bold text-white"
                        >
                            Online ordering is paused. Customers can’t place new
                            orders. Turn it back on in Menu &amp; slots.
                        </div>
                    )}
                    <main id="main" className="flex min-h-0 flex-1 flex-col">
                        {children}
                    </main>
                </div>
            </div>
        </>
    );
}

function SoundButton({
    sound,
    onClick,
}: {
    sound: SoundState;
    onClick: () => void;
}) {
    const look = {
        on: { icon: <BellRing className="size-4" />, label: 'Sound on' },
        off: { icon: <BellOff className="size-4" />, label: 'Sound off' },
        blocked: { icon: <Bell className="size-4" />, label: 'Tap for sound' },
    }[sound];

    return (
        <button
            type="button"
            onClick={onClick}
            aria-pressed={sound === 'on'}
            title="New order sound"
            className={cn(
                'inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-full px-3.5 text-sm font-bold whitespace-nowrap',
                sound === 'on'
                    ? 'bg-[#E3F0D8] text-ember-success'
                    : 'bg-[#FBEBD0] text-[#7A4B06]',
            )}
        >
            <span aria-hidden="true">{look.icon}</span>
            {look.label}
        </button>
    );
}

function OnlineStatus({ online }: { online: StaffToday['online'] }) {
    const look = {
        open: {
            label: 'Open',
            pill: 'bg-[#E3F0D8] text-ember-success',
            dot: 'bg-ember-success',
        },
        busy: {
            label: `Busy · +${online.extraMinutes} min`,
            pill: 'bg-[#FBEBD0] text-[#7A4B06]',
            dot: 'bg-[#B97A10]',
        },
        paused: {
            label: 'Paused',
            pill: 'bg-[#FBE3D6] text-[#7A1F15]',
            dot: 'bg-ember-danger',
        },
    }[online.status];

    return (
        <Link
            href={availability()}
            aria-label={`Online ordering: ${look.label}. Change in Menu and slots.`}
            className={cn(
                'inline-flex min-h-10 items-center gap-2 rounded-full px-3.5 text-sm font-bold whitespace-nowrap',
                look.pill,
            )}
        >
            <span className={cn('size-2.5 rounded-full', look.dot)} />
            Online: {look.label}
        </Link>
    );
}

function useClock(): string {
    const format = () =>
        new Date().toLocaleTimeString('en-US', {
            hour: 'numeric',
            minute: '2-digit',
        });
    const [time, setTime] = useState('');

    useEffect(() => {
        setTime(format());
        const id = window.setInterval(() => setTime(format()), 15000);

        return () => window.clearInterval(id);
    }, []);

    return time;
}
