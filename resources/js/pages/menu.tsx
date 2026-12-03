import { Head, router, usePage } from '@inertiajs/react';
import { Search, ShoppingBag } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { DishDialog } from '@/components/menu/dish-dialog';
import { DishRow } from '@/components/menu/dish-row';
import { OrderPanel } from '@/components/menu/order-panel';
import { OrderTimePicker } from '@/components/menu/order-time-picker';
import { TagPill } from '@/components/menu/tag-pill';
import { useCart } from '@/lib/cart';
import type { Dish, MenuCategory, OptionGroup, Ordering } from '@/lib/menu';
import {
    dayLabel,
    formatMinutes,
    inWindow,
    asapBlocked,
    matchesSearch,
    money,
    orderContext,
} from '@/lib/menu';
import { cn } from '@/lib/utils';
import { contact, home, login } from '@/routes';
import {
    destroy as unfavourite,
    store as favourite,
} from '@/routes/favourites';

type Props = {
    categories: MenuCategory[];
    optionGroups: Record<number, OptionGroup>;
    specialId: number | null;
    favouriteIds: number[];
    tags: Record<string, string>;
    ordering: Ordering;
};

const ALL = 'all';
const FAVOURITES = 'favourites';

export default function MenuPage({
    categories,
    optionGroups,
    specialId,
    favouriteIds,
    tags,
    ordering,
}: Props) {
    const { auth } = usePage().props;
    const cart = useCart();
    const [query, setQuery] = useState('');
    const [active, setActive] = useState<string>(ALL);
    const [openDish, setOpenDish] = useState<Dish | null>(null);
    const [saved, setSaved] = useState<number[]>(favouriteIds);

    useEffect(() => setSaved(favouriteIds), [favouriteIds]);

    // "Deals" in the main navigation links to #deals-combos.
    useEffect(() => {
        const slug = window.location.hash.slice(1);

        if (categories.some((c) => c.slug === slug)) {
            setActive(slug);
        }
    }, [categories]);

    const allDishes = useMemo(
        () => categories.flatMap((c) => c.dishes),
        [categories],
    );
    const special = allDishes.find((d) => d.id === specialId) ?? null;
    const at = orderContext(ordering, cart.orderTime);
    const closedNote = asapBlocked(ordering);

    const orderingLabel = cart.orderTime
        ? `${dayLabel(ordering.today, cart.orderTime.dayOffset)}, ${formatMinutes(cart.orderTime.minutes)}`
        : closedNote
          ? 'Pick a time'
          : 'ASAP';
    const orderingHint = cart.orderTime
        ? 'Scheduled. Change or cancel free until 2 hours before.'
        : closedNote
          ? closedNote
          : cart.mode === 'delivery'
            ? `Delivery in about ${ordering.deliveryEta}`
            : `Ready in about ${ordering.pickupEta}`;
    const whenShort = cart.orderTime
        ? `at ${formatMinutes(cart.orderTime.minutes)}`
        : 'right now';

    const unavailableNote = (
        dish: Dish,
        category: MenuCategory,
    ): string | null => {
        if (inWindow(dish.window, at) && inWindow(category.window, at)) {
            return null;
        }

        return `${dish.availabilityLabel ?? 'Not served at this time'} · not available ${whenShort}`;
    };

    const qtyByDish = useMemo(() => {
        const map: Record<number, number> = {};

        for (const line of cart.lines) {
            map[line.dishId] = (map[line.dishId] ?? 0) + line.qty;
        }

        return map;
    }, [cart.lines]);

    const toggleSaved = (dish: Dish) => {
        if (!auth.user) {
            router.visit(login());

            return;
        }

        const isSaved = saved.includes(dish.id);
        setSaved(
            isSaved
                ? saved.filter((id) => id !== dish.id)
                : [...saved, dish.id],
        );

        const options = {
            preserveScroll: true,
            preserveState: true,
            only: ['favouriteIds'],
        };

        if (isSaved) {
            router.delete(unfavourite.url(dish.slug), options);
        } else {
            router.post(favourite.url(dish.slug), {}, options);
        }
    };

    const sections = categories
        .filter(
            (c) => active === ALL || active === FAVOURITES || active === c.slug,
        )
        .map((c) => ({
            category: c,
            dishes: c.dishes.filter(
                (d) =>
                    d.listed &&
                    matchesSearch(d, query, tags) &&
                    (active !== FAVOURITES || saved.includes(d.id)),
            ),
        }))
        .filter((s) => s.dishes.length > 0);

    const chips = [
        {
            key: ALL,
            label: 'All',
            count: allDishes.filter((d) => d.listed).length,
        },
        ...(auth.user
            ? [{ key: FAVOURITES, label: '♥ Favourites', count: saved.length }]
            : []),
        ...categories
            .map((c) => ({
                key: c.slug,
                label: c.name,
                count: c.dishes.filter((d) => d.listed).length,
            }))
            .filter((c) => c.count > 0),
    ];

    const openIfOrderable = (dish: Dish, category: MenuCategory) => {
        if (!dish.soldOut && unavailableNote(dish, category) === null) {
            setOpenDish(dish);
        }
    };

    const specialCategory = special
        ? categories.find((c) => c.dishes.includes(special))
        : undefined;

    // Links from the home page (/menu?dish=margherita) open that dish straight away.
    useEffect(() => {
        const slug = new URLSearchParams(window.location.search).get('dish');
        const category = categories.find((c) =>
            c.dishes.some((d) => d.slug === slug),
        );
        const dish = category?.dishes.find((d) => d.slug === slug);

        if (dish && category) {
            document
                .getElementById(category.slug)
                ?.scrollIntoView({ block: 'start' });
            openIfOrderable(dish, category);
        }
        // Only on arrival.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <>
            <Head title="Menu" />

            {/* Hero */}
            <section className="relative overflow-hidden bg-ember-charcoal text-ember-cream">
                <img
                    src="/images/menu-hero.jpg"
                    alt=""
                    className="absolute inset-0 size-full object-cover"
                />
                <div className="absolute inset-0 bg-[rgba(20,18,16,0.72)]" />
                <div className="relative mx-auto flex max-w-[1240px] flex-col items-center gap-[18px] px-5 pt-16 pb-[72px] text-center md:px-8 md:pt-[88px] md:pb-24">
                    <nav
                        aria-label="Breadcrumb"
                        className="text-sm text-[#CFC4B4]"
                    >
                        <a
                            href={home().url}
                            className="text-[#CFC4B4] hover:text-ember-gold"
                        >
                            Home
                        </a>{' '}
                        <span aria-hidden="true">/</span>{' '}
                        <span className="text-ember-gold">Menu</span>
                    </nav>
                    <h1 className="font-display text-[clamp(44px,6vw,80px)] leading-none font-semibold tracking-[-1px]">
                        Our{' '}
                        <span className="font-normal text-ember-flame italic">
                            full
                        </span>{' '}
                        menu
                    </h1>
                    <p className="max-w-[560px] text-[17px] leading-relaxed text-[#E0D6C7] md:text-[19px]">
                        Smoked, grilled and made from scratch. Order for
                        delivery or pickup, or come eat by the fire.
                    </p>
                    <label className="mt-3 flex w-full max-w-[560px] items-center gap-3 rounded-full bg-ember-cream pr-2 pl-[22px]">
                        <Search
                            className="size-5 text-ember-text"
                            strokeWidth={2}
                            aria-hidden="true"
                        />
                        <span className="sr-only">Search the menu</span>
                        <input
                            type="search"
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder="Search brisket, burger, vegetarian…"
                            className="h-[58px] min-w-0 flex-1 border-none bg-transparent text-base text-ember-charcoal outline-none placeholder:text-ember-caption"
                        />
                        {query && (
                            <button
                                type="button"
                                onClick={() => setQuery('')}
                                className="h-11 cursor-pointer rounded-full bg-ember-charcoal px-[18px] font-bold text-ember-cream"
                            >
                                Clear
                            </button>
                        )}
                    </label>
                </div>
            </section>

            {/* Category chips */}
            <div className="sticky top-0 z-10 border-b border-[#E4D8C6] bg-ember-cream">
                <div
                    role="group"
                    aria-label="Menu categories"
                    className="mx-auto flex max-w-[1240px] [scrollbar-width:none] gap-2.5 overflow-x-auto px-5 py-4 md:px-8"
                >
                    {chips.map((chip) => {
                        const on = chip.key === active;

                        return (
                            <button
                                key={chip.key}
                                type="button"
                                aria-pressed={on}
                                onClick={() => setActive(chip.key)}
                                className={cn(
                                    'flex min-h-[46px] shrink-0 cursor-pointer items-center gap-2 rounded-full border pr-[18px] pl-5 text-[15px] font-bold whitespace-nowrap',
                                    on
                                        ? 'border-ember-charcoal bg-ember-charcoal text-ember-cream'
                                        : 'border-[#DCCFBD] bg-white text-ember-charcoal',
                                )}
                            >
                                {chip.label}
                                <span
                                    className={cn(
                                        'inline-flex h-[22px] min-w-[22px] items-center justify-center rounded-full px-1.5 text-xs',
                                        on
                                            ? 'bg-ember-flame text-ember-charcoal'
                                            : 'bg-ember-sand text-ember-text',
                                    )}
                                >
                                    {chip.count}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </div>

            <div className="mx-auto max-w-[1240px] px-5 pt-6 md:px-8">
                {ordering.paused && (
                    <p
                        role="status"
                        className="mb-4 rounded-2xl bg-[#FBE3D6] px-4 py-3 text-sm font-bold text-[#7A1F15]"
                    >
                        Online ordering is paused right now. Your bag is saved,
                        so please check back in a little while.
                    </p>
                )}
                <OrderTimePicker
                    ordering={ordering}
                    value={cart.orderTime}
                    onChange={cart.setOrderTime}
                    label={orderingLabel}
                    hint={orderingHint}
                />
            </div>

            <main
                id="main"
                className="mx-auto flex max-w-[1240px] flex-col gap-10 px-5 pt-7 pb-28 md:px-8 lg:flex-row lg:items-start"
            >
                <div className="flex min-w-0 flex-1 flex-col gap-14">
                    {special && specialCategory && active === ALL && !query && (
                        <article className="relative flex min-h-[300px] items-end overflow-hidden rounded-[28px] bg-ember-charcoal text-ember-cream">
                            {special.image && (
                                <img
                                    src={special.image}
                                    alt={special.name}
                                    className="absolute inset-0 size-full object-cover"
                                />
                            )}
                            <div className="absolute inset-0 bg-[linear-gradient(90deg,rgba(20,18,16,0.95)_0%,rgba(20,18,16,0.75)_45%,rgba(20,18,16,0.05)_100%)]" />
                            <div className="relative flex max-w-[440px] flex-col gap-3 p-7 md:p-9">
                                <span className="self-start rounded-full bg-ember-gold px-3 py-1.5 text-xs font-bold tracking-[1.5px] text-ember-charcoal uppercase">
                                    Chef’s special this week
                                </span>
                                <h2 className="font-display text-[32px] leading-[1.05] font-semibold md:text-[38px]">
                                    {special.name}
                                </h2>
                                {special.description && (
                                    <p className="text-[15px] leading-normal text-[#E0D6C7]">
                                        {special.description}
                                    </p>
                                )}
                                <div className="mt-1.5 flex items-center gap-4">
                                    <span className="font-display text-[34px] font-semibold text-ember-gold">
                                        {money(special.price)}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            openIfOrderable(
                                                special,
                                                specialCategory,
                                            )
                                        }
                                        className="h-[50px] cursor-pointer rounded-full bg-ember-flame px-6 text-[15px] font-bold text-ember-charcoal"
                                    >
                                        Add to order
                                    </button>
                                </div>
                            </div>
                        </article>
                    )}

                    {sections.map(({ category, dishes }) => (
                        <section
                            key={category.id}
                            id={category.slug}
                            aria-label={category.name}
                            className="flex scroll-mt-24 flex-col gap-2"
                        >
                            <div className="mb-2 flex items-end justify-between gap-4 border-b-2 border-ember-charcoal pb-3.5">
                                <div className="flex flex-col gap-1">
                                    <h2 className="font-display text-[30px] leading-[1.1] font-semibold md:text-4xl">
                                        {category.name}
                                    </h2>
                                    {category.description && (
                                        <span className="text-[15px] text-ember-text">
                                            {category.description}
                                        </span>
                                    )}
                                </div>
                                <span className="text-sm whitespace-nowrap text-ember-caption">
                                    {dishes.length}{' '}
                                    {dishes.length === 1 ? 'dish' : 'dishes'}
                                </span>
                            </div>
                            {dishes.map((dish) => (
                                <DishRow
                                    key={dish.id}
                                    dish={dish}
                                    tagLabels={tags}
                                    unavailableNote={unavailableNote(
                                        dish,
                                        category,
                                    )}
                                    inOrder={qtyByDish[dish.id] ?? 0}
                                    saved={saved.includes(dish.id)}
                                    onToggleSaved={() => toggleSaved(dish)}
                                    onOpen={() =>
                                        openIfOrderable(dish, category)
                                    }
                                />
                            ))}
                        </section>
                    ))}

                    {sections.length === 0 && (
                        <div className="flex flex-col items-center gap-3 rounded-3xl border border-ember-line bg-white p-12 text-center">
                            {active === FAVOURITES && !query ? (
                                <>
                                    <h2 className="font-display text-[28px] font-semibold">
                                        No favourites yet
                                    </h2>
                                    <p className="text-ember-text">
                                        Tap the heart on any dish to save it
                                        here.
                                    </p>
                                </>
                            ) : (
                                <>
                                    <h2 className="font-display text-[28px] font-semibold">
                                        No dishes match “{query}”
                                    </h2>
                                    <p className="text-ember-text">
                                        Try another word, like chicken, spicy or
                                        vegetarian.
                                    </p>
                                </>
                            )}
                            <button
                                type="button"
                                onClick={() => {
                                    setQuery('');
                                    setActive(ALL);
                                }}
                                className="mt-2 h-12 cursor-pointer rounded-full bg-ember-flame px-6 font-bold text-ember-charcoal"
                            >
                                Show all dishes
                            </button>
                        </div>
                    )}

                    <div className="flex flex-wrap items-center gap-5 rounded-[20px] border border-ember-line bg-white px-6 py-5 text-sm text-ember-text">
                        <span className="font-bold text-ember-charcoal">
                            Good to know
                        </span>
                        <span className="flex items-center gap-1.5">
                            <TagPill tag="veg" label="Vegetarian" />
                            No meat or fish
                        </span>
                        <span className="flex items-center gap-1.5">
                            <TagPill tag="spicy" label="Spicy" />
                            Brings the heat
                        </span>
                        <span>
                            All meat is halal. Tell us about allergies when you
                            order, or ask in the dish’s special instructions.
                        </span>
                    </div>
                </div>

                <div className="w-full lg:sticky lg:top-24 lg:w-[360px] lg:shrink-0">
                    <OrderPanel
                        ordering={ordering}
                        orderingLabel={orderingLabel}
                    />
                </div>
            </main>

            <section
                aria-label="Catering"
                className="bg-ember-gold text-ember-charcoal"
            >
                <div className="mx-auto flex max-w-[1240px] flex-wrap items-center justify-between gap-6 px-5 py-14 md:px-8">
                    <div className="flex max-w-[620px] flex-col gap-2">
                        <h2 className="font-display text-[clamp(28px,3vw,40px)] leading-[1.1] font-semibold">
                            Feeding a crowd?
                        </h2>
                        <p className="text-[17px] text-[#4A3A1E]">
                            We cater office lunches, weddings and parties from
                            15 to 300 guests.
                        </p>
                    </div>
                    <a
                        href={contact().url}
                        className="rounded-full bg-ember-charcoal px-[30px] py-[17px] font-bold text-ember-cream"
                    >
                        Ask about catering
                    </a>
                </div>
            </section>

            {/* Phones: the order panel sits below the menu, so keep a shortcut to it. */}
            {cart.count > 0 && (
                <a
                    href="#order"
                    className="fixed inset-x-4 bottom-4 z-20 flex h-14 items-center justify-between rounded-full bg-ember-flame px-6 font-bold text-ember-charcoal shadow-lg lg:hidden"
                >
                    <span className="flex items-center gap-2">
                        <ShoppingBag className="size-5" aria-hidden="true" />
                        View order · {cart.count}
                    </span>
                    <span className="font-display text-lg">
                        {money(cart.subtotal)}
                    </span>
                </a>
            )}

            <DishDialog
                dish={openDish}
                groups={optionGroups}
                tagLabels={tags}
                saved={openDish ? saved.includes(openDish.id) : false}
                onToggleSaved={() => openDish && toggleSaved(openDish)}
                onClose={() => setOpenDish(null)}
            />
        </>
    );
}
