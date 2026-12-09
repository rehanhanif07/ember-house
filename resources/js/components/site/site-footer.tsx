import { Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { contact, home, menu, policies } from '@/routes';

export function SiteFooter() {
    const year = new Date().getFullYear();
    const hours = (usePage().props.openingHours ?? []) as string[];
    const { site } = usePage().props;

    return (
        <footer className="bg-[#141210] text-[#CFC4B4]">
            <div className="mx-auto flex max-w-[1240px] flex-col gap-12 px-5 pt-[72px] pb-8 md:px-8">
                <div className="grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
                    <div className="flex flex-col gap-3.5">
                        <span className="flex items-center gap-2.5 font-display text-[25px] font-semibold text-ember-cream">
                            <AppLogoIcon className="size-7 text-ember-flame" />
                            Ember House
                        </span>
                        <span className="text-[15px] leading-relaxed">
                            Wood-fired kitchen serving Springfield since 2014.
                        </span>
                    </div>
                    <nav
                        aria-label="Footer"
                        className="flex flex-col gap-2.5 text-[15px]"
                    >
                        <span className="font-bold text-ember-cream">
                            Explore
                        </span>
                        <Link href={menu()} className="hover:text-ember-gold">
                            Menu
                        </Link>
                        <Link
                            href={`${menu().url}#deals-combos`}
                            className="hover:text-ember-gold"
                        >
                            Combo deals
                        </Link>
                        <Link
                            href={`${home().url}#story`}
                            className="hover:text-ember-gold"
                        >
                            Our story
                        </Link>
                        <Link
                            href="/reservations"
                            className="hover:text-ember-gold"
                        >
                            Book a table
                        </Link>
                        <Link
                            href={contact()}
                            className="hover:text-ember-gold"
                        >
                            Contact
                        </Link>
                    </nav>
                    <div className="flex flex-col gap-2.5 text-[15px]">
                        <span className="font-bold text-ember-cream">
                            Visit
                        </span>
                        <span>
                            {site.address}
                            <br />
                            {site.cityLine}
                        </span>
                        <a
                            href={`tel:${site.phone.replace(/[^\d+]/g, '')}`}
                            className="hover:text-ember-gold"
                        >
                            {site.phone}
                        </a>
                        {hours.map((h) => (
                            <span key={h}>{h}</span>
                        ))}
                    </div>
                </div>
                <div className="flex flex-wrap justify-between gap-3 border-t border-[#2B2622] pt-6 text-[13px] text-[#A89A88]">
                    <span>© {year} Ember House. All rights reserved.</span>
                    <nav aria-label="Policies" className="flex flex-wrap gap-4">
                        <Link
                            href={policies('privacy')}
                            className="hover:text-ember-gold"
                        >
                            Privacy
                        </Link>
                        <Link
                            href={policies('terms')}
                            className="hover:text-ember-gold"
                        >
                            Terms
                        </Link>
                        <Link
                            href={policies('refunds')}
                            className="hover:text-ember-gold"
                        >
                            Refunds
                        </Link>
                        <Link
                            href={policies('allergens')}
                            className="hover:text-ember-gold"
                        >
                            Allergens
                        </Link>
                    </nav>
                </div>
            </div>
        </footer>
    );
}
