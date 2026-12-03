import { Link, usePage } from '@inertiajs/react';
import { Cake, Heart, MapPin, Receipt, Star, Utensils } from 'lucide-react';
import type { ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { earnText } from '@/lib/club';
import type { ClubOffer } from '@/lib/club';
import { home } from '@/routes';

type Panel = 'signin' | 'join';

const PANELS: Record<
    Panel,
    {
        heading: ReactNode;
        perks: { icon: ReactNode; title: string; detail?: string }[];
    }
> = {
    signin: {
        heading: (
            <>
                Your favorites,{' '}
                <em className="font-normal text-ember-flame">one tap away</em>
            </>
        ),
        perks: [
            {
                icon: <Heart className="size-[18px]" strokeWidth={2.2} />,
                title: 'Your saved dishes, ready to reorder',
            },
            {
                icon: <Receipt className="size-[18px]" strokeWidth={2.2} />,
                title: 'Track every order as it cooks',
            },
            {
                icon: <MapPin className="size-[18px]" strokeWidth={2.2} />,
                title: 'Saved addresses for faster checkout',
            },
        ],
    },
    join: {
        heading: (
            <>
                Make yourself{' '}
                <em className="font-normal text-ember-flame">at home</em>
            </>
        ),
        perks: [
            {
                icon: <Heart className="size-[18px]" strokeWidth={2.2} />,
                title: 'Save your favorites',
                detail: 'Tap the heart on any dish',
            },
            {
                icon: <MapPin className="size-[18px]" strokeWidth={2.2} />,
                title: 'Saved addresses',
                detail: 'Check out in a couple of taps',
            },
            {
                icon: <Receipt className="size-[18px]" strokeWidth={2.2} />,
                title: 'Track your orders',
                detail: 'From our fire to your door',
            },
            {
                icon: <Utensils className="size-[18px]" strokeWidth={2.2} />,
                title: 'Book a table',
                detail: 'Pick your time in under a minute',
            },
        ],
    },
};

/** The sign-up panel while the Ember Club is on, with its current rules. */
function joinClub(club: ClubOffer): (typeof PANELS)[Panel] {
    const treat = club.treat
        ? [
              {
                  icon: <Cake className="size-[18px]" strokeWidth={2.2} />,
                  title: 'A treat on your birthday',
                  detail: club.treat,
              },
          ]
        : [];

    return {
        heading: (
            <>
                Join the{' '}
                <em className="font-normal text-ember-flame">Ember Club</em>
            </>
        ),
        perks: [
            {
                icon: <Star className="size-[18px]" strokeWidth={2.2} />,
                title: earnText(club),
                detail:
                    club.welcome > 0
                        ? `${club.welcome} welcome points when you verify your email`
                        : 'Spend them on rewards at checkout',
            },
            ...treat,
            ...PANELS.join.perks.slice(0, 4 - treat.length - 1),
        ],
    };
}

/**
 * Sign in, create account and the other account screens: a photo panel with what an
 * account gives you, and the form on the right. On phones the panel shrinks to a header.
 */
export default function AuthLayout({
    title = '',
    description = '',
    panel = 'signin',
    children,
}: {
    title?: string;
    description?: string;
    panel?: Panel;
    children: ReactNode;
}) {
    const club = usePage().props.club as ClubOffer | null | undefined;
    const content = panel === 'join' && club ? joinClub(club) : PANELS[panel];

    return (
        <div className="flex min-h-screen flex-col bg-ember-cream font-sans text-ember-charcoal lg:flex-row">
            <aside className="relative flex shrink-0 flex-col justify-between overflow-hidden bg-ember-charcoal text-ember-cream lg:min-h-screen lg:w-1/2">
                <img
                    src="/images/home/kitchen-poster.jpg"
                    alt=""
                    className="absolute inset-0 size-full object-cover"
                />
                <div className="absolute inset-0 bg-[linear-gradient(180deg,rgba(20,18,16,0.55)_0%,rgba(20,18,16,0.35)_40%,rgba(20,18,16,0.95)_85%)]" />
                <Link
                    href={home()}
                    className="relative flex items-center gap-2.5 px-6 py-6 text-ember-cream lg:px-14 lg:py-10"
                >
                    <AppLogoIcon className="size-[34px] text-ember-flame" />
                    <span className="font-display text-[27px] font-semibold">
                        Ember House
                    </span>
                </Link>
                <div className="relative hidden max-w-[560px] flex-col gap-[22px] px-14 pb-14 lg:flex">
                    <h2 className="font-display text-[52px] leading-[1.02] font-semibold">
                        {content.heading}
                    </h2>
                    <ul className="flex flex-col gap-3.5 text-base text-[#E9DFD0]">
                        {content.perks.map((perk) => (
                            <li
                                key={perk.title}
                                className="flex items-center gap-3"
                            >
                                <span
                                    aria-hidden="true"
                                    className="flex size-9 shrink-0 items-center justify-center rounded-full bg-ember-flame text-ember-charcoal"
                                >
                                    {perk.icon}
                                </span>
                                <span className="flex flex-col">
                                    <span
                                        className={
                                            perk.detail
                                                ? 'font-bold text-ember-cream'
                                                : undefined
                                        }
                                    >
                                        {perk.title}
                                    </span>
                                    {perk.detail && (
                                        <span className="text-sm text-[#CFC4B4]">
                                            {perk.detail}
                                        </span>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            </aside>

            <main
                id="main"
                className="flex flex-1 items-start justify-center px-5 py-8 lg:items-center lg:px-8 lg:py-8"
            >
                <div className="flex w-full max-w-[440px] flex-col gap-4">
                    {(title || description) && (
                        <div className="flex flex-col gap-2">
                            {title && (
                                <h1 className="font-display text-[30px] leading-[1.08] font-semibold md:text-[34px]">
                                    {title}
                                </h1>
                            )}
                            {description && (
                                <p className="text-[15px] leading-normal text-ember-text">
                                    {description}
                                </p>
                            )}
                        </div>
                    )}
                    {children}
                </div>
            </main>
        </div>
    );
}
