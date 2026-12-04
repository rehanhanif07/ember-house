import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    Clock,
    Flame,
    Leaf,
    Play,
    Plus,
    Soup,
    Star,
    Truck,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { money } from '@/lib/menu';
import { cn } from '@/lib/utils';
import { menu } from '@/routes';
import { create as reservationsCreate } from '@/routes/reservations';

type DishCard = {
    slug: string;
    name: string;
    description: string | null;
    price: number;
    image: string | null;
    prepMinutes: number | null;
    tag: string | null;
    category: string;
};

type Props = {
    /** The top of the page and the yellow strip, set in Admin → Home page. */
    hero: {
        badge: string;
        headline: [string, string, string];
        intro: string;
        image: string | null;
        imageAlt: string;
        bannerImage: string | null;
        bannerTitle: string;
        bannerText: string;
        showFrom: boolean;
        stats: { value: string; label: string }[];
    };
    /** The small dish card on the header picture; null hides it. */
    special: (DishCard & { label: string }) | null;
    fromPrice: number | null;
    featured: DishCard[];
    categories: { slug: string; name: string }[];
    deals: (DishCard & { badge: string | null })[];
    restaurant: {
        address: string;
        cityLine: string;
        phone: string;
        email: string;
        hours: string[];
        founded: number;
    };
    reviews: { quote: string; name: string; meta: string }[];
};

/** Menu link that opens straight into the dish's options. */
const dishHref = (slug: string) =>
    `${menu().url}?dish=${encodeURIComponent(slug)}`;
const telHref = (phone: string) => `tel:${phone.replace(/[^\d+]/g, '')}`;

export default function Home({
    hero,
    special,
    fromPrice,
    featured,
    categories,
    deals,
    restaurant,
    reviews,
}: Props) {
    const [active, setActive] = useState('all');
    const shown =
        active === 'all'
            ? featured
            : featured.filter((d) => d.category === active);

    return (
        <>
            <Head title="Wood-fired kitchen" />

            {/* Hero */}
            <section id="top" className="bg-ember-charcoal text-ember-cream">
                <div className="mx-auto grid max-w-[1240px] items-center gap-14 px-5 pt-12 pb-20 md:px-8 md:pt-16 md:pb-[104px] lg:grid-cols-2">
                    <div className="flex flex-col gap-6">
                        <span className="flex items-center gap-2 self-start rounded-full border border-[#3A352F] bg-[#2B2622] px-4 py-2 text-[13px] font-bold tracking-[2px] text-ember-gold uppercase">
                            <span className="size-2 rounded-full bg-ember-flame" />
                            {hero.badge}
                        </span>
                        <h1 className="font-display text-[clamp(46px,6vw,80px)] leading-none font-semibold tracking-[-1.5px]">
                            {hero.headline[0]}
                            {hero.headline[1] && (
                                <span className="font-normal text-ember-flame italic">
                                    {hero.headline[1]}
                                </span>
                            )}
                            {hero.headline[2]}
                        </h1>
                        <p className="max-w-[520px] text-lg leading-relaxed text-[#CFC4B4] md:text-[19px]">
                            {hero.intro}
                        </p>
                        <div className="mt-2 flex flex-wrap gap-3.5">
                            <Link
                                href={menu()}
                                className="flex items-center gap-2.5 rounded-full bg-ember-flame px-[30px] py-[17px] text-base font-bold text-ember-charcoal"
                            >
                                Order now
                                <ArrowRight
                                    className="size-[18px]"
                                    strokeWidth={2.2}
                                    aria-hidden="true"
                                />
                            </Link>
                            <a
                                href={reservationsCreate().url}
                                className="rounded-full border-[1.5px] border-[#6B6258] px-7 py-4 text-base font-medium text-ember-cream"
                            >
                                Book a table
                            </a>
                        </div>
                        {hero.stats.length > 0 && (
                            <dl className="mt-6 grid grid-cols-3 gap-4 border-t border-[#3A352F] pt-7">
                                {hero.stats.map((s, i) => (
                                    <Stat
                                        key={i}
                                        value={s.value}
                                        label={s.label}
                                    />
                                ))}
                            </dl>
                        )}
                    </div>

                    {hero.image && (
                        <div className="relative min-h-[420px] md:min-h-[560px]">
                            <div className="absolute inset-y-0 right-0 left-12 overflow-hidden rounded-[300px_300px_28px_28px] border border-[#3A352F]">
                                <img
                                    src={hero.image}
                                    alt={hero.imageAlt}
                                    className="block size-full object-cover"
                                />
                            </div>
                            {hero.showFrom && fromPrice !== null && (
                                <div className="absolute top-12 left-0 flex size-[120px] flex-col items-center justify-center rounded-full border-[6px] border-ember-charcoal bg-ember-gold text-center text-ember-charcoal">
                                    <span className="text-xs font-bold tracking-[1px] uppercase">
                                        From
                                    </span>
                                    <span className="font-display text-[30px] leading-none font-semibold">
                                        {money(fromPrice)}
                                    </span>
                                </div>
                            )}
                            {special && (
                                <Link
                                    href={dishHref(special.slug)}
                                    className="absolute bottom-12 left-0 flex max-w-[290px] items-center gap-3.5 rounded-[20px] bg-ember-cream px-5 py-4 text-ember-charcoal"
                                >
                                    {special.image && (
                                        <img
                                            src={special.image}
                                            alt=""
                                            className="size-14 shrink-0 rounded-[14px] object-cover"
                                        />
                                    )}
                                    <span className="flex flex-col gap-0.5">
                                        <span className="text-[15px] font-bold">
                                            {special.name}
                                        </span>
                                        <span className="text-[13px] text-ember-text">
                                            {special.label} ·{' '}
                                            {money(special.price)}
                                        </span>
                                    </span>
                                </Link>
                            )}
                        </div>
                    )}
                </div>
            </section>

            {/* Promise strip */}
            <section
                aria-label="Why guests love us"
                className="bg-ember-flame text-ember-charcoal"
            >
                <ul className="mx-auto grid max-w-[1240px] gap-6 px-5 py-[26px] sm:grid-cols-2 md:px-8 lg:grid-cols-4">
                    <PromiseItem
                        icon={
                            <Soup className="size-[26px]" strokeWidth={1.8} />
                        }
                    >
                        Fresh ingredients daily
                    </PromiseItem>
                    <PromiseItem
                        icon={
                            <Flame className="size-[26px]" strokeWidth={1.8} />
                        }
                    >
                        Charcoal and wood fired
                    </PromiseItem>
                    <PromiseItem
                        icon={
                            <Leaf className="size-[26px]" strokeWidth={1.8} />
                        }
                    >
                        Halal certified
                    </PromiseItem>
                    <PromiseItem
                        icon={
                            <Truck className="size-[26px]" strokeWidth={1.8} />
                        }
                    >
                        Hot, fast delivery
                    </PromiseItem>
                </ul>
            </section>

            {/* Guest favourites */}
            {featured.length > 0 && (
                <section id="menu" className="bg-ember-cream">
                    <div className="mx-auto flex max-w-[1240px] flex-col gap-10 px-5 py-20 md:px-8 md:py-28">
                        <SectionTitle eyebrow="Our menu" center>
                            Guest favorites from{' '}
                            <em className="font-normal text-ember-link">
                                the grill
                            </em>
                        </SectionTitle>
                        <p className="-mt-6 self-center text-center text-lg text-ember-text">
                            Every dish is cooked to order. Pick a category to
                            explore.
                        </p>
                        <div
                            role="group"
                            aria-label="Menu categories"
                            className="flex flex-wrap justify-center gap-2.5"
                        >
                            {[
                                { slug: 'all', name: 'All dishes' },
                                ...categories,
                            ].map((c) => (
                                <button
                                    key={c.slug}
                                    type="button"
                                    aria-pressed={active === c.slug}
                                    onClick={() => setActive(c.slug)}
                                    className={cn(
                                        'min-h-[46px] cursor-pointer rounded-full border px-6 text-[15px] font-bold text-ember-charcoal transition-colors duration-200',
                                        active === c.slug
                                            ? 'border-ember-flame bg-ember-flame'
                                            : 'border-[#DCCFBD] bg-white hover:border-ember-charcoal',
                                    )}
                                >
                                    {c.name}
                                </button>
                            ))}
                        </div>
                        <div className="grid gap-7 sm:grid-cols-2 lg:grid-cols-3">
                            {shown.map((d) => (
                                <article
                                    key={d.slug}
                                    className="eh-dish flex flex-col rounded-[28px] border border-ember-line bg-white p-3"
                                >
                                    <div className="relative h-[250px] overflow-hidden rounded-[20px] bg-ember-sand">
                                        {d.image && (
                                            <img
                                                src={d.image}
                                                alt={d.name}
                                                loading="lazy"
                                                className="block size-full object-cover"
                                            />
                                        )}
                                        {d.tag && (
                                            <span className="absolute top-3.5 left-3.5 rounded-full bg-ember-charcoal px-3 py-1.5 text-xs font-bold tracking-[0.5px] text-ember-gold">
                                                {d.tag}
                                            </span>
                                        )}
                                        {d.prepMinutes && (
                                            <span className="absolute right-3.5 bottom-3.5 flex items-center gap-1.5 rounded-full bg-ember-cream px-3 py-1.5 text-[13px] font-bold">
                                                <Clock
                                                    className="size-3.5 text-ember-link"
                                                    strokeWidth={2.2}
                                                    aria-hidden="true"
                                                />
                                                {d.prepMinutes} min
                                            </span>
                                        )}
                                    </div>
                                    <div className="flex grow flex-col gap-2.5 px-3 pt-5 pb-2.5">
                                        <h3 className="font-display text-[23px] leading-tight font-semibold">
                                            {d.name}
                                        </h3>
                                        {d.description && (
                                            <p className="grow text-[15px] leading-normal text-ember-text">
                                                {d.description}
                                            </p>
                                        )}
                                        <div className="mt-2.5 flex items-center justify-between border-t border-dashed border-[#DCCFBD] pt-4">
                                            <span className="flex flex-col">
                                                <span className="text-xs font-medium text-ember-caption">
                                                    Price
                                                </span>
                                                <span className="font-display text-[26px] font-semibold text-ember-link">
                                                    {money(d.price)}
                                                </span>
                                            </span>
                                            <Link
                                                href={dishHref(d.slug)}
                                                aria-label={`Add ${d.name} to your order`}
                                                className="flex h-12 items-center gap-2 rounded-full bg-ember-charcoal pr-5 pl-4 text-[15px] font-bold text-ember-cream"
                                            >
                                                <Plus
                                                    className="size-[18px]"
                                                    strokeWidth={2.4}
                                                    aria-hidden="true"
                                                />
                                                Add
                                            </Link>
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                        <Link
                            href={menu()}
                            className="self-center rounded-full border-[1.5px] border-ember-charcoal px-[30px] py-[15px] font-bold"
                        >
                            View full menu
                        </Link>
                    </div>
                </section>
            )}

            <KitchenVideo />

            {/* Deals */}
            {deals.length > 0 && (
                <section id="deals" className="bg-white">
                    <div className="mx-auto flex max-w-[1240px] flex-col gap-12 px-5 py-20 md:px-8 md:py-28">
                        <div className="flex flex-wrap items-end justify-between gap-6">
                            <SectionTitle eyebrow="Combo deals">
                                More food, better value
                            </SectionTitle>
                            <p className="max-w-[400px] text-[17px] leading-relaxed text-ember-text">
                                Feeding the family or the whole office? Our
                                combos are built to share.
                            </p>
                        </div>
                        <div className="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
                            {deals.map((d, i) => (
                                <article
                                    key={d.slug}
                                    className="eh-deal relative flex min-h-[440px] flex-col justify-end overflow-hidden rounded-[28px] bg-ember-charcoal text-ember-cream"
                                >
                                    {d.image && (
                                        <img
                                            src={d.image}
                                            alt={d.name}
                                            loading="lazy"
                                            className="absolute inset-0 size-full object-cover"
                                        />
                                    )}
                                    <div className="absolute inset-0 bg-[linear-gradient(180deg,rgba(20,18,16,0)_25%,rgba(20,18,16,0.92)_85%)]" />
                                    {d.badge && (
                                        <span
                                            className={cn(
                                                'absolute top-5 right-5 rounded-full px-3.5 py-2 text-sm font-bold text-ember-charcoal',
                                                i % 2 === 1
                                                    ? 'bg-ember-gold'
                                                    : 'bg-ember-flame',
                                            )}
                                        >
                                            {d.badge}
                                        </span>
                                    )}
                                    <div className="relative flex flex-col gap-2.5 p-7">
                                        <h3 className="font-display text-[28px] font-semibold">
                                            {d.name}
                                        </h3>
                                        {d.description && (
                                            <p className="text-[15px] leading-normal text-[#E9DFD0]">
                                                {d.description}
                                            </p>
                                        )}
                                        <div className="mt-2 flex items-center justify-between">
                                            <span className="font-display text-[32px] font-semibold text-ember-gold">
                                                {money(d.price)}
                                            </span>
                                            <Link
                                                href={dishHref(d.slug)}
                                                className="rounded-full bg-ember-cream px-5 py-3 font-bold text-ember-charcoal"
                                            >
                                                Order deal
                                            </Link>
                                        </div>
                                    </div>
                                </article>
                            ))}
                        </div>
                    </div>
                </section>
            )}

            {/* Story */}
            <section id="story" className="scroll-mt-4 bg-ember-cream">
                <div className="mx-auto grid max-w-[1240px] items-center gap-16 px-5 py-20 md:px-8 md:py-28 lg:grid-cols-2">
                    <div className="grid grid-cols-2 gap-4">
                        <img
                            src="/images/home/chef.jpg"
                            alt="Chef plating a dish under warm copper lamps"
                            loading="lazy"
                            className="block h-[340px] w-full rounded-3xl object-cover md:h-[460px]"
                        />
                        <div className="flex flex-col gap-4 pt-14">
                            <img
                                src="/images/home/dining-room.jpg"
                                alt="Dining room with dark wood floors and warm lighting"
                                loading="lazy"
                                className="block h-[180px] w-full rounded-3xl object-cover md:h-[240px]"
                            />
                            <div className="flex flex-col gap-1.5 rounded-3xl bg-ember-charcoal p-6 text-ember-cream">
                                <span className="font-display text-[34px] leading-none font-semibold text-ember-gold md:text-[44px]">
                                    Since {restaurant.founded}
                                </span>
                                <span className="text-sm text-[#CFC4B4]">
                                    Cooking over real fire
                                </span>
                            </div>
                        </div>
                    </div>
                    <div className="flex flex-col gap-[22px]">
                        <SectionTitle eyebrow="Our story">
                            One kitchen, one fire,{' '}
                            <em className="font-normal text-ember-link">
                                cooked with care
                            </em>
                        </SectionTitle>
                        <p className="text-lg leading-[1.7] text-ember-text">
                            Ember House started with a simple idea: cook honest
                            food over real fire and serve it like family. Every
                            dish is prepared in our own kitchen, from the spice
                            rubs to the sauces.
                        </p>
                        <p className="text-lg leading-[1.7] text-ember-text">
                            Our chefs start the smokers before sunrise, so by
                            the time you sit down, the brisket has been resting
                            in oak smoke for twelve hours.
                        </p>
                        <div className="mt-2 grid grid-cols-2 gap-4">
                            <Feature
                                icon={
                                    <Flame
                                        className="size-6"
                                        strokeWidth={1.8}
                                    />
                                }
                            >
                                Expert chefs
                            </Feature>
                            <Feature
                                icon={
                                    <Leaf
                                        className="size-6"
                                        strokeWidth={1.8}
                                    />
                                }
                            >
                                Local produce
                            </Feature>
                        </div>
                    </div>
                </div>
            </section>

            {/* How it works */}
            <section
                aria-label="How ordering works"
                className="bg-ember-charcoal text-ember-cream"
            >
                <div className="mx-auto flex max-w-[1240px] flex-col gap-12 px-5 py-20 md:px-8 md:py-24">
                    <SectionTitle eyebrow="How it works" center dark>
                        From our fire to your door
                    </SectionTitle>
                    <ol className="grid gap-6 md:grid-cols-3">
                        <Step n="01" title="Pick your meal">
                            Browse the menu and add your favorites to the order.
                        </Step>
                        <Step n="02" title="We fire it up">
                            Our chefs cook it fresh the moment your order comes
                            in.
                        </Step>
                        <Step n="03" title="Delivered hot">
                            Packed to keep the heat in and at your door in about
                            30 minutes.
                        </Step>
                    </ol>
                </div>
            </section>

            {/* Gallery */}
            <section id="gallery" className="bg-ember-cream">
                <div className="mx-auto flex max-w-[1240px] flex-col gap-10 px-5 py-20 md:px-8 md:py-28">
                    <SectionTitle eyebrow="Gallery">
                        A look around Ember House
                    </SectionTitle>
                    <div className="grid auto-rows-[160px] grid-cols-2 gap-4 md:auto-rows-[220px] md:grid-cols-4">
                        <GalleryImage
                            src="/images/home/dining-hall.jpg"
                            alt="Bright dining hall with wooden tables and hanging lamps"
                            className="col-span-2 row-span-2"
                        />
                        <GalleryImage
                            src="/images/home/flatbread.jpg"
                            alt="BBQ chicken flatbread on a wooden board"
                        />
                        <GalleryImage
                            src="/images/home/pav-bhaji.jpg"
                            alt="Pav bhaji with buttered buns"
                        />
                        <GalleryImage
                            src="/images/home/candlelit-table.jpg"
                            alt="Plated dish at a candlelit dinner table"
                        />
                        <GalleryImage
                            src="/images/home/chocolate-cake.jpg"
                            alt="Chocolate drip cake"
                        />
                    </div>
                </div>
            </section>

            {/* Reviews */}
            {reviews.length > 0 && (
                <section aria-label="Guest reviews" className="bg-white">
                    <div className="mx-auto flex max-w-[1240px] flex-col gap-12 px-5 py-20 md:px-8 md:py-28">
                        <SectionTitle eyebrow="Reviews" center>
                            What our guests say
                        </SectionTitle>
                        <div className="grid gap-6 lg:grid-cols-3">
                            {reviews.map((r) => (
                                <figure
                                    key={r.name}
                                    className="flex flex-col gap-[18px] rounded-[28px] bg-ember-cream p-8"
                                >
                                    <div
                                        role="img"
                                        aria-label="5 out of 5 stars"
                                        className="flex gap-1"
                                    >
                                        {[1, 2, 3, 4, 5].map((s) => (
                                            <Star
                                                key={s}
                                                className="size-5 fill-ember-flame text-ember-flame"
                                                aria-hidden="true"
                                            />
                                        ))}
                                    </div>
                                    <blockquote className="font-display text-xl leading-normal">
                                        “{r.quote}”
                                    </blockquote>
                                    <figcaption className="mt-auto flex items-center gap-3">
                                        <span
                                            aria-hidden="true"
                                            className="flex size-11 items-center justify-center rounded-full bg-ember-charcoal font-bold text-ember-gold"
                                        >
                                            {r.name.charAt(0)}
                                        </span>
                                        <span className="flex flex-col">
                                            <span className="font-bold">
                                                {r.name}
                                            </span>
                                            <span className="text-[13px] text-ember-text">
                                                {r.meta}
                                            </span>
                                        </span>
                                    </figcaption>
                                </figure>
                            ))}
                        </div>
                    </div>
                </section>
            )}

            {/* Book a table and visit */}
            <section
                id="reserve"
                className="scroll-mt-4 bg-ember-charcoal text-ember-cream"
            >
                <div className="mx-auto grid max-w-[1240px] items-start gap-14 px-5 py-20 md:px-8 md:py-28 lg:grid-cols-2">
                    <div className="flex flex-col gap-[22px]">
                        <SectionTitle eyebrow="Reservations" dark>
                            Save your seat{' '}
                            <em className="font-normal text-ember-flame">
                                by the fire
                            </em>
                        </SectionTitle>
                        <p className="max-w-[480px] text-lg leading-[1.7] text-[#CFC4B4]">
                            Book a table for dinner with friends, a family
                            get-together or a birthday. For bigger groups, call
                            us and we’ll plan it with you.
                        </p>
                        <img
                            src="/images/home/candlelit-table.jpg"
                            alt="Candlelit table set for dinner"
                            loading="lazy"
                            className="block h-[220px] w-full rounded-3xl object-cover"
                        />
                    </div>
                    <div
                        id="visit"
                        className="flex scroll-mt-4 flex-col gap-6 rounded-[28px] bg-ember-cream p-8 text-ember-charcoal md:p-10"
                    >
                        <div className="flex items-center justify-between gap-3">
                            <h3 className="font-display text-[28px] font-semibold">
                                Book a table
                            </h3>
                            <span className="rounded-full bg-[#FBE3D6] px-3 py-1.5 text-xs font-bold text-[#8F3212]">
                                Free booking
                            </span>
                        </div>
                        <p className="text-[15px] leading-relaxed text-ember-text">
                            Pick your time online in under a minute. Tell us
                            about birthdays, high chairs or a window seat.
                        </p>
                        <Link
                            href={reservationsCreate()}
                            className="flex h-14 items-center justify-center rounded-full bg-ember-flame text-base font-bold text-ember-charcoal"
                        >
                            Book a table
                        </Link>
                        <dl className="grid gap-6 border-t border-dashed border-[#DCCFBD] pt-6 sm:grid-cols-2">
                            <VisitDetail label="Opening hours">
                                {restaurant.hours.map((h) => (
                                    <span key={h} className="block">
                                        {h}
                                    </span>
                                ))}
                            </VisitDetail>
                            <VisitDetail label="Find us">
                                {restaurant.address}
                                <br />
                                {restaurant.cityLine}
                            </VisitDetail>
                            <VisitDetail label="Call">
                                <a
                                    href={telHref(restaurant.phone)}
                                    className="text-ember-charcoal"
                                >
                                    {restaurant.phone}
                                </a>
                            </VisitDetail>
                            <VisitDetail label="Email">
                                <a
                                    href={`mailto:${restaurant.email}`}
                                    className="[overflow-wrap:anywhere] text-ember-charcoal"
                                >
                                    {restaurant.email}
                                </a>
                            </VisitDetail>
                        </dl>
                    </div>
                </div>
            </section>

            {/* Order online */}
            <section
                aria-label="Order online"
                className="bg-ember-gold text-ember-charcoal"
            >
                <div className="mx-auto flex max-w-[1240px] flex-wrap items-center justify-between gap-7 px-5 py-16 md:px-8">
                    <div className="flex flex-wrap items-center gap-6">
                        {hero.bannerImage && (
                            <img
                                src={hero.bannerImage}
                                alt=""
                                className="size-24 rounded-full border-4 border-ember-charcoal object-cover"
                            />
                        )}
                        <div className="flex max-w-[560px] flex-col gap-2">
                            <h2 className="font-display text-[clamp(30px,3.4vw,44px)] leading-[1.1] font-semibold text-balance">
                                {hero.bannerTitle}
                            </h2>
                            <p className="text-[17px] text-[#4A3A1E]">
                                {hero.bannerText}
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-3">
                        <Link
                            href={menu()}
                            className="rounded-full bg-ember-charcoal px-[30px] py-[17px] font-bold text-ember-cream"
                        >
                            Start your order
                        </Link>
                        <a
                            href={telHref(restaurant.phone)}
                            className="rounded-full border-[1.5px] border-ember-charcoal px-7 py-4 font-bold"
                        >
                            Call {restaurant.phone}
                        </a>
                    </div>
                </div>
            </section>
        </>
    );
}

/**
 * Full-bleed kitchen video, muted and looping. The 3 MB file only loads when the
 * section comes near the screen, and plays only while it's visible. People who
 * prefer less motion see the still poster instead.
 */
function KitchenVideo() {
    const video = useRef<HTMLVideoElement>(null);
    const [src, setSrc] = useState<string | undefined>(undefined);

    useEffect(() => {
        const el = video.current;

        if (
            !el ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ) {
            return;
        }

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    setSrc('/media/kitchen.mp4');
                    void el.play().catch(() => undefined);
                } else {
                    el.pause();
                }
            },
            { rootMargin: '200px 0px' },
        );

        observer.observe(el);

        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        if (src) {
            void video.current?.play().catch(() => undefined);
        }
    }, [src]);

    return (
        <section
            aria-label="Crafted over open flame"
            className="relative flex min-h-[620px] items-center overflow-hidden bg-ember-charcoal text-ember-cream"
        >
            <video
                ref={video}
                src={src}
                poster="/images/home/kitchen-poster.jpg"
                muted
                loop
                playsInline
                preload="none"
                aria-hidden="true"
                className="absolute inset-0 size-full object-cover"
            />
            <div className="absolute inset-0 bg-[rgba(20,18,16,0.62)]" />
            <div className="relative mx-auto flex w-full max-w-[1240px] flex-col items-center gap-6 px-5 py-24 text-center md:px-8 md:py-28">
                <span className="text-sm font-bold tracking-[3px] text-ember-gold uppercase">
                    Inside our kitchen
                </span>
                <h2 className="max-w-[900px] font-display text-[clamp(44px,6vw,86px)] leading-none font-semibold tracking-[-1px]">
                    Crafted over{' '}
                    <em className="font-normal text-ember-flame">open flame</em>
                </h2>
                <p className="max-w-[620px] text-lg leading-relaxed text-[#E9DFD0] md:text-xl">
                    Real charcoal. Real wood smoke. Seasoned by hand and cooked
                    the slow way, because great flavor can’t be rushed.
                </p>
                <div className="mt-2 flex flex-wrap justify-center gap-3.5">
                    <Link
                        href={menu()}
                        className="rounded-full bg-ember-flame px-[30px] py-[17px] text-base font-bold text-ember-charcoal"
                    >
                        Taste it tonight
                    </Link>
                    <a
                        href="#story"
                        className="flex items-center gap-2.5 rounded-full border-[1.5px] border-ember-cream px-[26px] py-4 text-base font-medium text-ember-cream"
                    >
                        <Play
                            className="size-[18px] fill-current"
                            aria-hidden="true"
                        />
                        Our story
                    </a>
                </div>
            </div>
        </section>
    );
}

function SectionTitle({
    eyebrow,
    children,
    center = false,
    dark = false,
}: {
    eyebrow: string;
    children: ReactNode;
    center?: boolean;
    dark?: boolean;
}) {
    return (
        <div
            className={cn(
                'flex flex-col gap-3',
                center && 'items-center text-center',
            )}
        >
            <span
                className={cn(
                    'text-sm font-bold tracking-[2.5px] uppercase',
                    dark ? 'text-ember-gold' : 'text-ember-link',
                )}
            >
                {eyebrow}
            </span>
            <h2 className="font-display text-[clamp(34px,4.4vw,56px)] leading-[1.06] font-semibold">
                {children}
            </h2>
        </div>
    );
}

function Stat({ value, label }: { value: string; label: string }) {
    return (
        <div className="flex flex-col gap-1">
            <dt className="order-2 text-[13px] text-[#CFC4B4]">{label}</dt>
            <dd className="order-1 font-display text-[26px] font-semibold text-ember-gold sm:text-[32px]">
                {value}
            </dd>
        </div>
    );
}

function PromiseItem({
    icon,
    children,
}: {
    icon: ReactNode;
    children: ReactNode;
}) {
    return (
        <li className="flex items-center gap-3 text-base font-bold">
            <span aria-hidden="true">{icon}</span>
            {children}
        </li>
    );
}

function Feature({ icon, children }: { icon: ReactNode; children: ReactNode }) {
    return (
        <div className="flex items-center gap-3.5 rounded-[20px] border border-ember-line bg-white p-5">
            <span
                aria-hidden="true"
                className="flex size-12 shrink-0 items-center justify-center rounded-[14px] bg-[#FBE3D6] text-ember-link"
            >
                {icon}
            </span>
            <span className="text-[15px] font-bold">{children}</span>
        </div>
    );
}

function Step({
    n,
    title,
    children,
}: {
    n: string;
    title: string;
    children: ReactNode;
}) {
    return (
        <li className="flex flex-col gap-3.5 rounded-3xl border border-[#3A352F] bg-[#24211D] p-8">
            <span
                aria-hidden="true"
                className="font-display text-5xl leading-none font-semibold text-ember-flame"
            >
                {n}
            </span>
            <h3 className="text-xl font-bold">{title}</h3>
            <p className="text-[15px] leading-relaxed text-[#CFC4B4]">
                {children}
            </p>
        </li>
    );
}

function GalleryImage({
    src,
    alt,
    className,
}: {
    src: string;
    alt: string;
    className?: string;
}) {
    return (
        <div className={cn('overflow-hidden rounded-3xl', className)}>
            <img
                src={src}
                alt={alt}
                loading="lazy"
                className="block size-full object-cover transition-transform duration-500 hover:scale-105"
            />
        </div>
    );
}

function VisitDetail({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-1.5">
            <dt className="text-sm font-bold text-ember-link">{label}</dt>
            <dd className="text-[15px] leading-relaxed">{children}</dd>
        </div>
    );
}
