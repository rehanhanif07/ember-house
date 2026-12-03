import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarDays,
    MapPin,
    MessageSquare,
    Search,
    ShoppingBag,
    X,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { money } from '@/lib/menu';
import { account, contact, home, login, menu, policies } from '@/routes';
import { brokenLink } from '@/routes/contact';
import { create as bookTable } from '@/routes/reservations';

type Props = {
    path: string;
    dishes: { name: string; slug: string; price: number; image: string }[];
};

const orders = account.url({ query: { tab: 'orders' } });

const PAGES = [
    {
        title: 'Full menu',
        sub: 'Starters, grill, mains, desserts and drinks',
        href: menu().url,
        keys: 'food order dishes burger brisket ribs tikka drinks deals',
    },
    {
        title: 'Book a table',
        sub: 'Reserve online in under a minute',
        href: bookTable().url,
        keys: 'reserve reservation booking dinner',
    },
    {
        title: 'Track my order',
        sub: 'See where your food is',
        href: orders,
        keys: 'delivery status driver rider where',
    },
    {
        title: 'My account',
        sub: 'Orders, favorites and rewards',
        href: account().url,
        keys: 'profile points addresses',
    },
    {
        title: 'Sign in',
        sub: 'Or create an account',
        href: login().url,
        keys: 'login log register password',
    },
    {
        title: 'Contact and hours',
        sub: 'Address, phone, opening hours',
        href: contact().url,
        keys: 'email location parking directions open help',
    },
    {
        title: 'Allergen guide',
        sub: 'Check dishes for allergens',
        href: policies('allergens').url,
        keys: 'allergy allergies nuts gluten milk dairy halal',
    },
    {
        title: 'Privacy, terms and refunds',
        sub: 'Our policies in plain language',
        href: policies('privacy').url,
        keys: 'cancel policy legal',
    },
    {
        title: 'Homepage',
        sub: 'Start over from the beginning',
        href: home().url,
        keys: 'main',
    },
];

export default function NotFound({ path, dishes }: Props) {
    const [query, setQuery] = useState('');
    const [reported, setReported] = useState(false);
    const q = query.trim().toLowerCase();
    const results = q
        ? PAGES.filter((p) =>
              `${p.title} ${p.sub} ${p.keys}`.toLowerCase().includes(q),
          )
        : [];

    return (
        <>
            <Head title="Page not found" />
            <div className="bg-ember-charcoal text-ember-cream">
                <main
                    id="main"
                    className="mx-auto flex max-w-[880px] flex-col items-center gap-8 px-5 pt-10 pb-[88px] text-center md:px-8 md:pt-14"
                >
                    <SmokingPlate />
                    <div className="flex flex-col items-center gap-3">
                        <h1 className="font-display text-[38px] leading-[1.05] font-semibold md:text-[52px]">
                            This page went up{' '}
                            <em className="font-normal text-ember-flame">
                                in smoke
                            </em>
                        </h1>
                        <p className="max-w-[560px] text-lg leading-relaxed text-[#CFC4B4]">
                            The link may be old or mistyped. Let’s get you back
                            to the good stuff.
                        </p>
                    </div>

                    <div className="flex w-full max-w-[560px] flex-col gap-2.5 text-left">
                        <label className="flex items-center gap-2.5 rounded-full bg-ember-cream pr-1.5 pl-[18px] text-ember-charcoal focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-ember-flame">
                            <Search
                                className="size-5 text-ember-text"
                                aria-hidden="true"
                            />
                            <span className="sr-only">
                                What were you looking for?
                            </span>
                            <input
                                type="text"
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder="What were you looking for?"
                                className="h-14 min-w-0 flex-1 bg-transparent text-base outline-none"
                            />
                            {q && (
                                <button
                                    type="button"
                                    onClick={() => setQuery('')}
                                    aria-label="Clear search"
                                    className="flex size-11 cursor-pointer items-center justify-center rounded-full bg-ember-charcoal text-ember-cream"
                                >
                                    <X className="size-4" aria-hidden="true" />
                                </button>
                            )}
                        </label>
                        {results.length > 0 && (
                            <div className="flex flex-col rounded-[20px] bg-ember-cream p-2 text-ember-charcoal">
                                <span
                                    aria-live="polite"
                                    className="px-3 py-1.5 text-xs font-bold text-ember-caption"
                                >
                                    {results.length}{' '}
                                    {results.length === 1 ? 'match' : 'matches'}
                                </span>
                                {results.map((r) => (
                                    <Link
                                        key={r.title}
                                        href={r.href}
                                        className="flex min-h-14 items-center justify-between gap-3 rounded-[14px] px-3 py-1.5 hover:bg-ember-sand"
                                    >
                                        <span className="flex flex-col">
                                            <span className="text-[15px] font-bold">
                                                {r.title}
                                            </span>
                                            <span className="text-[13px] text-ember-text">
                                                {r.sub}
                                            </span>
                                        </span>
                                        <span
                                            aria-hidden="true"
                                            className="font-bold text-ember-link"
                                        >
                                            →
                                        </span>
                                    </Link>
                                ))}
                            </div>
                        )}
                        {q && results.length === 0 && (
                            <p
                                aria-live="polite"
                                className="rounded-2xl bg-[#2B2622] px-4 py-3 text-sm text-[#E9DFD0]"
                            >
                                Nothing matched. Try “menu”, “book” or “hours”,
                                or{' '}
                                <Link
                                    href={contact()}
                                    className="text-ember-gold underline"
                                >
                                    contact us
                                </Link>
                                .
                            </p>
                        )}
                    </div>

                    <div className="grid w-full grid-cols-2 gap-3 text-left md:grid-cols-4">
                        <Tile
                            href={menu().url}
                            icon={<ShoppingBag className="size-6" />}
                            title="Order food"
                            sub="See the full menu"
                        />
                        <Tile
                            href={bookTable().url}
                            icon={<CalendarDays className="size-6" />}
                            title="Book a table"
                            sub="Free to reserve"
                        />
                        <Tile
                            href={orders}
                            icon={<MapPin className="size-6" />}
                            title="Track an order"
                            sub="Live delivery status"
                        />
                        <Tile
                            href={contact().url}
                            icon={<MessageSquare className="size-6" />}
                            title="Get help"
                            sub="Hours and contact"
                        />
                    </div>

                    {dishes.length > 0 && (
                        <div className="flex w-full flex-col gap-3 text-left">
                            <span className="text-[13px] font-bold tracking-[2px] text-ember-gold uppercase">
                                While you’re here
                            </span>
                            <div className="grid grid-cols-2 gap-2.5 md:grid-cols-3">
                                {dishes.map((d) => (
                                    <Link
                                        key={d.slug}
                                        href={menu.url({
                                            query: { dish: d.slug },
                                        })}
                                        className="relative block aspect-[4/3] overflow-hidden rounded-[18px]"
                                    >
                                        <img
                                            src={d.image}
                                            alt=""
                                            className="size-full object-cover"
                                        />
                                        <span className="absolute inset-x-0 bottom-0 bg-[linear-gradient(180deg,rgba(20,18,16,0)_0%,rgba(20,18,16,0.9)_70%)] px-2.5 pt-6 pb-2.5 text-sm font-bold">
                                            {d.name} · {money(d.price)}
                                        </span>
                                    </Link>
                                ))}
                            </div>
                        </div>
                    )}

                    <div className="flex flex-col items-center gap-2 pt-2 text-sm font-bold">
                        {reported ? (
                            <span role="status" className="text-ember-gold">
                                Thanks! We’ll fix it.
                            </span>
                        ) : (
                            <button
                                type="button"
                                onClick={() =>
                                    router.post(
                                        brokenLink.url(),
                                        { path },
                                        {
                                            preserveState: true,
                                            preserveScroll: true,
                                            onSuccess: () => setReported(true),
                                        },
                                    )
                                }
                                className="min-h-11 cursor-pointer rounded-full border border-[#3A352F] px-[18px] text-[#CFC4B4]"
                            >
                                Report this broken link
                            </button>
                        )}
                        <Link
                            href={home()}
                            className="flex min-h-11 items-center text-ember-gold underline"
                        >
                            Back to homepage
                        </Link>
                    </div>
                </main>
            </div>
        </>
    );
}

function Tile({
    href,
    icon,
    title,
    sub,
}: {
    href: string;
    icon: ReactNode;
    title: string;
    sub: string;
}) {
    return (
        <Link
            href={href}
            className="flex flex-col gap-2 rounded-[20px] border-[1.5px] border-[#3A352F] bg-[#24211D] p-[18px] hover:border-ember-flame"
        >
            <span aria-hidden="true" className="text-ember-flame">
                {icon}
            </span>
            <span className="font-bold">{title}</span>
            <span className="text-[13px] text-[#CFC4B4]">{sub}</span>
        </Link>
    );
}

function SmokingPlate() {
    return (
        <div
            role="img"
            aria-label="404, with the zero drawn as a smoking plate"
            className="flex items-center justify-center gap-2 font-display text-[112px] leading-none font-semibold text-ember-gold md:gap-3.5 md:text-[168px]"
        >
            <style>{`
                @keyframes eh-flicker { 0%, 100% { transform: scale(1) rotate(-2deg); } 50% { transform: scale(1.06) rotate(2deg); opacity: 0.85; } }
                @keyframes eh-smoke { 0% { transform: translateY(0); opacity: 0.55; } 100% { transform: translateY(-26px); opacity: 0; } }
                .eh-flame { transform-box: fill-box; transform-origin: 50% 90%; animation: eh-flicker 1.6s ease-in-out infinite; }
                .eh-smoke { animation: eh-smoke 2.4s ease-out infinite; }
                .eh-smoke-2 { animation-delay: 0.8s; }
                @media (prefers-reduced-motion: reduce) { .eh-flame, .eh-smoke { animation: none; } }
            `}</style>
            <span aria-hidden="true">4</span>
            <svg
                aria-hidden="true"
                viewBox="0 0 120 120"
                fill="none"
                className="size-[100px] md:size-[150px]"
            >
                <circle
                    cx="60"
                    cy="68"
                    r="44"
                    fill="#2B2622"
                    stroke="#F2B441"
                    strokeWidth="5"
                />
                <circle
                    cx="60"
                    cy="68"
                    r="30"
                    stroke="#3A352F"
                    strokeWidth="3"
                />
                <g stroke="#8E8377" strokeWidth="3" strokeLinecap="round">
                    <path className="eh-smoke" d="M48 30c-6-6 6-10 0-16" />
                    <path
                        className="eh-smoke eh-smoke-2"
                        d="M72 30c-6-6 6-10 0-16"
                    />
                </g>
                <g className="eh-flame">
                    <path
                        d="M60 46c4 9 12 13 12 25a12 12 0 0 1-24 0c0-5 2-8.5 5-11 .6 4.3 3 6.6 5.8 6.6 0-7.8-1.5-13.8 1.2-20.6z"
                        fill="#E85D2A"
                    />
                    <path
                        d="M60 66c2 4 5 6 5 10a5 5 0 0 1-10 0c0-2.5 1.5-4 3-5 .3 1.5 1 2.4 2 2.4 0-2.6-.5-5.4 0-7.4z"
                        fill="#F2B441"
                    />
                </g>
            </svg>
            <span aria-hidden="true">4</span>
        </div>
    );
}
