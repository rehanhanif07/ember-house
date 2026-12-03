import { Link, usePage } from '@inertiajs/react';
import { Menu as MenuIcon, ShoppingBag } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useInitials } from '@/hooks/use-initials';
import { useCart } from '@/lib/cart';
import { cn } from '@/lib/utils';
import { account, contact, home, login, menu } from '@/routes';

type NavItem = { label: string; href: string; match?: string };

const NAV: NavItem[] = [
    { label: 'Home', href: home().url, match: '/' },
    { label: 'Menu', href: menu().url, match: '/menu' },
    { label: 'Deals', href: `${menu().url}#deals-combos` },
    { label: 'Reservations', href: '/reservations', match: '/reservations' },
    { label: 'Contact', href: contact().url, match: '/contact' },
];

export function SiteHeader() {
    const { auth } = usePage().props;
    const page = usePage();
    const { count } = useCart();
    const getInitials = useInitials();
    const path = page.url.split(/[?#]/)[0];
    const onMenu = path === menu().url;
    const orderHref = onMenu ? '#order' : `${menu().url}#order`;

    const isCurrent = (item: NavItem) =>
        item.match !== undefined && item.match === path;

    return (
        <header className="border-b border-[#2B2622] bg-ember-charcoal text-ember-cream">
            <div className="mx-auto flex max-w-[1240px] items-center justify-between gap-6 px-5 py-4 md:px-8 md:py-[18px]">
                <Link
                    href={home()}
                    aria-label="Ember House home"
                    className="flex items-center gap-2.5 text-ember-cream"
                >
                    <AppLogoIcon className="size-[30px] text-ember-flame" />
                    <span className="font-display text-[22px] font-semibold md:text-[25px]">
                        Ember House
                    </span>
                </Link>

                <nav
                    aria-label="Main"
                    className="hidden items-center gap-[30px] text-[15px] md:flex"
                >
                    {NAV.map((item) => (
                        <Link
                            key={item.label}
                            href={item.href}
                            aria-current={isCurrent(item) ? 'page' : undefined}
                            className={cn(
                                'pb-1.5 text-[#E9DFD0] transition-colors hover:text-ember-gold',
                                isCurrent(item) &&
                                    'border-b-2 border-ember-gold pb-1 font-bold text-ember-gold',
                            )}
                        >
                            {item.label}
                        </Link>
                    ))}
                </nav>

                <div className="flex items-center gap-3 md:gap-5">
                    {auth.user ? (
                        <Link
                            href={account()}
                            aria-label={`Your account, ${auth.user.name}`}
                            className="hidden items-center gap-2.5 text-[15px] font-bold text-ember-cream lg:flex"
                        >
                            <span
                                aria-hidden="true"
                                className="flex size-[38px] items-center justify-center rounded-full bg-ember-gold text-sm text-ember-charcoal"
                            >
                                {getInitials(auth.user.name)}
                            </span>
                            {auth.user.name.split(' ')[0]}
                        </Link>
                    ) : (
                        <Link
                            href={login()}
                            className="hidden text-[15px] font-bold text-ember-cream hover:text-ember-gold lg:inline"
                        >
                            Sign in
                        </Link>
                    )}

                    <a
                        href={orderHref}
                        className="flex items-center gap-2 rounded-full bg-ember-flame px-4 py-3 text-[15px] font-bold text-ember-charcoal md:px-[22px]"
                    >
                        <ShoppingBag
                            className="size-[18px]"
                            aria-hidden="true"
                        />
                        <span className="hidden sm:inline">Your order ·</span>
                        <span aria-label={`${count} items in your order`}>
                            {count}
                        </span>
                    </a>

                    <Sheet>
                        <SheetTrigger
                            aria-label="Open menu"
                            className="flex size-11 items-center justify-center rounded-full border border-[#3A332C] text-ember-cream md:hidden"
                        >
                            <MenuIcon className="size-5" />
                        </SheetTrigger>
                        <SheetContent
                            side="right"
                            className="w-[300px] border-l-0 bg-ember-charcoal p-6 text-ember-cream"
                        >
                            <SheetTitle className="font-display text-2xl text-ember-cream">
                                Ember House
                            </SheetTitle>
                            <nav
                                aria-label="Main"
                                className="mt-6 flex flex-col gap-1 text-lg"
                            >
                                {NAV.map((item) => (
                                    <Link
                                        key={item.label}
                                        href={item.href}
                                        aria-current={
                                            isCurrent(item) ? 'page' : undefined
                                        }
                                        className={cn(
                                            'rounded-xl px-3 py-3 text-[#E9DFD0]',
                                            isCurrent(item) &&
                                                'bg-[#2B2622] font-bold text-ember-gold',
                                        )}
                                    >
                                        {item.label}
                                    </Link>
                                ))}
                                <Link
                                    href={auth.user ? account() : login()}
                                    className="mt-4 rounded-xl px-3 py-3 font-bold text-ember-cream"
                                >
                                    {auth.user ? 'Your account' : 'Sign in'}
                                </Link>
                            </nav>
                        </SheetContent>
                    </Sheet>
                </div>
            </div>
        </header>
    );
}
