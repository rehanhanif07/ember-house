import { Link, usePage } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { useInitials } from '@/hooks/use-initials';
import { account, home, menu } from '@/routes';

/** Pared-back header for checkout and payment: no navigation to wander off to. */
export function CheckoutHeader() {
    const { auth } = usePage().props;
    const getInitials = useInitials();

    return (
        <header className="border-b border-[#2B2622] bg-ember-charcoal text-ember-cream">
            <div className="mx-auto flex max-w-[1240px] items-center justify-between gap-4 px-5 py-4 md:px-8 md:py-[18px]">
                <Link
                    href={home()}
                    aria-label="Ember House home"
                    className="flex items-center gap-2.5 text-ember-cream"
                >
                    <AppLogoIcon className="size-[30px] text-ember-flame" />
                    <span className="hidden font-display text-[25px] font-semibold sm:inline">
                        Ember House
                    </span>
                </Link>
                <span className="flex items-center gap-2 text-sm text-[#CFC4B4]">
                    <Lock className="size-4" aria-hidden="true" />
                    Secure checkout
                </span>
                <div className="flex items-center gap-5">
                    {auth.user && (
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
                    )}
                    <Link
                        href={menu()}
                        className="rounded-full border-[1.5px] border-[#6B6258] px-4 py-2.5 text-[15px] font-bold text-ember-cream"
                    >
                        Back to menu
                    </Link>
                </div>
            </div>
        </header>
    );
}
