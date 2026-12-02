import { Link, usePage } from '@inertiajs/react';
import { CalendarDays, LayoutGrid, ShoppingBag } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { useInitials } from '@/hooks/use-initials';
import { money } from '@/lib/menu';
import { cn } from '@/lib/utils';
import { kitchen, orders } from '@/routes/staff';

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
    badges = {},
    canManageOrders = true,
    children,
}: {
    current: 'kitchen' | 'orders';
    title: string;
    today: { date: string; completed: number; revenue: number };
    badges?: Partial<Record<string, number>>;
    /** Kitchen-only staff don't see the orders board. */
    canManageOrders?: boolean;
    children: ReactNode;
}) {
    const { auth } = usePage().props;
    const getInitials = useInitials();
    const clock = useClock();

    const nav: NavItem[] = [
        ...(canManageOrders
            ? [
                  {
                      key: 'orders',
                      label: 'Orders',
                      href: orders().url,
                      icon: <ShoppingBag className="size-6" />,
                      badge: badges.orders,
                  },
              ]
            : []),
        {
            key: 'kitchen',
            label: 'Kitchen',
            href: kitchen().url,
            icon: <AppLogoIcon className="size-6" />,
            badge: badges.kitchen,
        },
        {
            key: 'bookings',
            label: 'Bookings',
            href: '/admin/reservations',
            icon: <CalendarDays className="size-6" />,
            external: true,
        },
        {
            key: 'admin',
            label: 'Admin',
            href: '/admin',
            icon: <LayoutGrid className="size-6" />,
            external: true,
        },
    ];

    return (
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
                        'relative flex min-h-[72px] w-[76px] flex-col items-center justify-center gap-1.5 rounded-2xl text-xs font-bold',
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
                                {today.completed === 1 ? 'order' : 'orders'} ·{' '}
                                {money(today.revenue)}
                            </strong>
                        </span>
                        <span
                            className="min-w-24 text-right font-display text-2xl font-semibold"
                            aria-label={`Time ${clock}`}
                        >
                            {clock}
                        </span>
                    </div>
                </header>
                <main id="main" className="flex min-h-0 flex-1 flex-col">
                    {children}
                </main>
            </div>
        </div>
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
