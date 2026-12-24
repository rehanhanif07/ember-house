import { router, usePage } from '@inertiajs/react';
import { ArrowRight, MessageCircle, Send, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { DishDialog } from '@/components/menu/dish-dialog';
import { useCart } from '@/lib/cart';
import type { CartLine } from '@/lib/cart';
import { findPostcode, intentFor } from '@/lib/chat';
import { getJson, HttpError, postJson } from '@/lib/http';
import type {
    Dish,
    MenuCategory,
    OptionGroup,
    Ordering,
} from '@/lib/menu';
import { inWindow, money, orderContext } from '@/lib/menu';
import { cn } from '@/lib/utils';
import { checkout, contact, login } from '@/routes';
import * as chat from '@/routes/chat';
import {
    destroy as unfavourite,
    store as favourite,
} from '@/routes/favourites';
import { create as bookTable } from '@/routes/reservations';

/**
 * "Ask Ember": the chat assistant on customer pages. Phase 1 has no AI: buttons and simple
 * keywords, answered from the same data as the website. Dishes are added with the menu's own
 * dish popup, so the basket, options and checkout are the real ones.
 */

type MenuData = {
    categories: MenuCategory[];
    optionGroups: Record<number, OptionGroup>;
    specialId: number | null;
    favouriteIds: number[];
    tags: Record<string, string>;
    ordering: Ordering;
    allergens: string[];
};

type ChatOrder = {
    number: string;
    statusLabel: string;
    live: boolean;
    when: string | null;
    summary: string;
    total: number;
    url: string;
};

type Action =
    | { kind: 'main' }
    | { kind: 'order' }
    | { kind: 'category'; slug: string }
    | { kind: 'special' }
    | { kind: 'hours' }
    | { kind: 'delivery' }
    | { kind: 'orders' }
    | { kind: 'reorder'; lines: Omit<CartLine, 'key'>[] }
    | { kind: 'booking' }
    | { kind: 'party'; party: number }
    | { kind: 'date'; party: number; date: string; label: string }
    | { kind: 'allergens' }
    | { kind: 'avoid'; allergen: string }
    | { kind: 'contact' };

type Chip = { label: string; action: Action };
type Link = { label: string; href: string };
type DishPick = { dish: Dish; category: MenuCategory };

type Message = {
    id: number;
    from: 'bot' | 'me';
    text?: string;
    lines?: string[];
    note?: string;
    chips?: Chip[];
    links?: Link[];
    dishes?: DishPick[];
    orders?: ChatOrder[];
};

const MAIN_CHIPS: Chip[] = [
    { label: 'Order food', action: { kind: 'order' } },
    { label: 'Opening hours', action: { kind: 'hours' } },
    { label: 'Do you deliver to me?', action: { kind: 'delivery' } },
    { label: 'My orders', action: { kind: 'orders' } },
    { label: 'Book a table', action: { kind: 'booking' } },
    { label: 'Allergens', action: { kind: 'allergens' } },
];

const ALLERGY_NOTE =
    'Based on our allergen list. Recipes can change, so please tell us about any allergy when you order and check with our team.';

let nextId = 1;

export function ChatWidget() {
    const page = usePage();
    const { auth, site, chatbotAi } = page.props;
    const cart = useCart();

    const [open, setOpen] = useState(false);
    const [messages, setMessages] = useState<Message[]>([]);
    const [status, setStatus] = useState<{ open: boolean; label: string } | null>(null);
    const [input, setInput] = useState('');
    const [waitingFor, setWaitingFor] = useState<'postcode' | null>(null);
    const [busy, setBusy] = useState(false);
    const [menu, setMenu] = useState<MenuData | null>(null);
    const [saved, setSaved] = useState<number[]>([]);
    const [openDish, setOpenDish] = useState<Dish | null>(null);
    const countBefore = useRef(0);
    const closedDish = useRef<Dish | null>(null);
    // The conversation so far with the AI (text only), sent with each new question.
    const [aiHistory, setAiHistory] = useState<{ role: 'user' | 'assistant'; content: string }[]>([]);
    const logRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);

    const bot = (message: Omit<Message, 'id' | 'from'>) =>
        setMessages((m) => [...m, { ...message, id: nextId++, from: 'bot' }]);
    const me = (text: string) =>
        setMessages((m) => [...m, { id: nextId++, from: 'me', text }]);

    // Say hello the first time the chat opens.
    useEffect(() => {
        if (!open || messages.length > 0) {
            return;
        }

        getJson<{
            status: { open: boolean; label: string };
            firstName: string | null;
        }>(chat.start.url())
            .then((data) => {
                setStatus(data.status);
                bot({
                    text: `Hi${data.firstName ? ` ${data.firstName}` : ''}! I’m the Ember House assistant. What can I help you with?`,
                    chips: MAIN_CHIPS,
                });
            })
            .catch(() =>
                bot({
                    text: 'Hi! I’m the Ember House assistant. What can I help you with?',
                    chips: MAIN_CHIPS,
                }),
            );
        // Only on first open.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open]);

    useEffect(() => {
        logRef.current?.scrollTo({ top: logRef.current.scrollHeight, behavior: 'smooth' });
    }, [messages]);

    useEffect(() => {
        if (open) {
            inputRef.current?.focus();
        }
    }, [open]);

    const loadMenu = async (): Promise<MenuData> => {
        if (menu) {
            return menu;
        }

        const data = await getJson<MenuData>(chat.menu.url());
        setMenu(data);
        setSaved(data.favouriteIds);

        return data;
    };

    const failed = () =>
        bot({
            text: `Sorry, something went wrong. Please try again, or call us on ${site.phone}.`,
            chips: [{ label: 'Back to start', action: { kind: 'main' } }],
        });

    /** Why a dish can't be added right now, or null when it can. */
    const blockedReason = (data: MenuData, pick: DishPick): string | null => {
        if (data.ordering.paused) {
            return 'Ordering paused';
        }

        if (pick.dish.soldOut) {
            return 'Sold out';
        }

        const at = orderContext(data.ordering, cart.orderTime);

        return inWindow(pick.dish.window, at) && inWindow(pick.category.window, at)
            ? null
            : (pick.dish.availabilityLabel ?? 'Not available now');
    };

    const listed = (data: MenuData): DishPick[] =>
        data.categories.flatMap((category) =>
            category.dishes
                .filter((dish) => dish.listed)
                .map((dish) => ({ dish, category })),
        );

    const search = (data: MenuData, query: string): DishPick[] => {
        const words = query
            .toLowerCase()
            .split(/[^a-z0-9]+/)
            .filter((w) => w.length > 2 && !['the', 'and', 'with', 'for', 'have', 'you', 'any', 'some', 'want'].includes(w))
            .map((w) => w.replace(/s$/, ''));

        if (words.length === 0) {
            return [];
        }

        const text = (p: DishPick) =>
            [
                p.dish.name,
                p.dish.description ?? '',
                p.category.name,
                ...p.dish.tags.map((t) => data.tags[t] ?? t),
            ]
                .join(' ')
                .toLowerCase();

        const all = listed(data);
        const every = all.filter((p) => words.every((w) => text(p).includes(w)));

        return (every.length > 0 ? every : all.filter((p) => words.some((w) => text(p).includes(w)))).slice(0, 6);
    };

    const run = async (action: Action, label?: string) => {
        if (label) {
            me(label);
        }

        setWaitingFor(null);

        try {
            setBusy(true);
            await answer(action);
        } catch {
            failed();
        } finally {
            setBusy(false);
        }
    };

    const answer = async (action: Action) => {
        switch (action.kind) {
            case 'main':
                bot({ text: 'What can I help you with?', chips: MAIN_CHIPS });

                return;

            case 'hours': {
                const data = await getJson<{
                    status: { open: boolean; label: string };
                    hours: string[];
                }>(chat.hours.url());
                setStatus(data.status);
                bot({
                    text: data.status.label,
                    lines: data.hours,
                    chips: [
                        { label: 'Order food', action: { kind: 'order' } },
                        { label: 'Something else', action: { kind: 'main' } },
                    ],
                });

                return;
            }

            case 'delivery':
                setWaitingFor('postcode');
                bot({ text: 'What’s your postcode? Type it below, like SE1 7PB.' });
                inputRef.current?.focus();

                return;

            case 'order': {
                const data = await loadMenu();

                if (data.ordering.paused) {
                    bot({
                        text: 'Online ordering is paused right now. Your basket is saved, so please check back in a little while.',
                        chips: [{ label: 'Something else', action: { kind: 'main' } }],
                    });

                    return;
                }

                const chips: Chip[] = data.categories
                    .filter((c) => c.dishes.some((d) => d.listed))
                    .map((c) => ({ label: c.name, action: { kind: 'category', slug: c.slug } }));

                if (data.specialId) {
                    chips.unshift({ label: '★ Chef’s special', action: { kind: 'special' } });
                }

                bot({
                    text: 'What would you like? Pick a category, or type a dish (like “burger” or “spicy”).',
                    chips,
                });

                return;
            }

            case 'category': {
                const data = await loadMenu();
                const category = data.categories.find((c) => c.slug === action.slug);
                const dishes = listed(data).filter((p) => p.category.slug === action.slug);

                bot({
                    text: category ? `${category.name}:` : 'Here’s what we have:',
                    dishes,
                    chips: [{ label: 'Other categories', action: { kind: 'order' } }],
                });

                return;
            }

            case 'special': {
                const data = await loadMenu();
                const pick = listed(data).find((p) => p.dish.id === data.specialId);

                bot(
                    pick
                        ? { text: 'This week’s chef’s special:', dishes: [pick] }
                        : { text: 'There’s no special this week.', chips: [{ label: 'See the menu', action: { kind: 'order' } }] },
                );

                return;
            }

            case 'allergens': {
                const data = await loadMenu();
                bot({
                    text: 'Which allergen do you need to avoid? I’ll show dishes without it.',
                    chips: data.allergens.map((a) => ({ label: a, action: { kind: 'avoid', allergen: a } })),
                });

                return;
            }

            case 'avoid': {
                const data = await loadMenu();
                const safe = listed(data).filter(
                    (p) => !p.dish.soldOut && !p.dish.allergens.includes(action.allergen),
                );

                bot(
                    safe.length > 0
                        ? {
                              text: `Dishes without ${action.allergen.toLowerCase()} (${safe.length}):`,
                              dishes: safe.slice(0, 8),
                              note: ALLERGY_NOTE,
                              chips: [
                                  { label: 'Another allergen', action: { kind: 'allergens' } },
                                  { label: 'Something else', action: { kind: 'main' } },
                              ],
                          }
                        : {
                              text: `Sorry, every dish on the menu lists ${action.allergen.toLowerCase()}. Please call us on ${site.phone} and we’ll see what we can do.`,
                              note: ALLERGY_NOTE,
                          },
                );

                return;
            }

            case 'orders': {
                if (!auth.user) {
                    bot({
                        text: 'Sign in to see your orders. Each order also has its own tracking page, linked in your confirmation email.',
                        links: [{ label: 'Sign in', href: login.url() }],
                    });

                    return;
                }

                const data = await getJson<{
                    orders: ChatOrder[];
                    reorder: { number: string; lines: Omit<CartLine, 'key'>[] } | null;
                }>(chat.orders.url());

                if (data.orders.length === 0) {
                    bot({
                        text: 'You haven’t ordered with us yet.',
                        chips: [{ label: 'Order food', action: { kind: 'order' } }],
                    });

                    return;
                }

                bot({
                    text: 'Your latest orders:',
                    orders: data.orders,
                    chips: data.reorder
                        ? [{ label: `Order ${data.reorder.number} again`, action: { kind: 'reorder', lines: data.reorder.lines } }]
                        : [],
                });

                return;
            }

            case 'reorder':
                action.lines.forEach((line) => cart.add(line));
                bot({
                    text: `Added ${action.lines.reduce((n, l) => n + l.qty, 0)} items at today’s prices.`,
                    links: [{ label: 'Go to checkout', href: checkout.url() }],
                    chips: [{ label: 'Add something else', action: { kind: 'order' } }],
                });

                return;

            case 'booking': {
                const data = await getJson<{ online: boolean; maxParty: number }>(chat.booking.url());

                if (!data.online) {
                    bot({ text: `Online booking is off at the moment. Please call us on ${site.phone}.` });

                    return;
                }

                bot({
                    text: `How many people? (Online bookings are for up to ${data.maxParty}; for more, please call us.)`,
                    chips: Array.from({ length: data.maxParty }, (_, i) => ({
                        label: String(i + 1),
                        action: { kind: 'party', party: i + 1 },
                    })),
                });

                return;
            }

            case 'party': {
                const data = await getJson<{ dates: { date: string; label: string }[] }>(chat.booking.url());
                bot({
                    text: 'Which day?',
                    chips: data.dates.map((d) => ({
                        label: d.label,
                        action: { kind: 'date', party: action.party, date: d.date, label: d.label },
                    })),
                });

                return;
            }

            case 'date': {
                const data = await getJson<{ times: string[] }>(
                    `${chat.booking.url()}?party=${action.party}&date=${action.date}`,
                );

                bot(
                    data.times.length > 0
                        ? {
                              text: `Free times for ${action.party} on ${action.label}:`,
                              lines: [data.times.slice(0, 16).join(' · ')],
                              note: 'Pick your time on the booking page to confirm.',
                              links: [{ label: 'Book a table', href: bookTable.url() }],
                          }
                        : {
                              text: `Sorry, we’re full for ${action.party} on ${action.label}.`,
                              chips: [{ label: 'Another day', action: { kind: 'party', party: action.party } }],
                          },
                );

                return;
            }

            case 'contact':
                bot({
                    text: `Call us on ${site.phone}, or find us at ${site.address}, ${site.cityLine}.`,
                    links: [{ label: 'Contact page', href: contact.url() }],
                });

                return;
        }
    };

    const checkDelivery = async (postcode: string) => {
        setBusy(true);

        try {
            const data = await postJson<{ delivers: boolean; message: string }>(
                chat.delivery.url(),
                { postcode },
            );
            bot({
                text: data.message,
                chips: data.delivers
                    ? [{ label: 'Order food', action: { kind: 'order' } }, { label: 'Something else', action: { kind: 'main' } }]
                    : [{ label: 'Try another postcode', action: { kind: 'delivery' } }, { label: 'Something else', action: { kind: 'main' } }],
            });
        } catch (error) {
            if (error instanceof HttpError && error.status === 422) {
                setWaitingFor('postcode');
                bot({ text: 'Please type a postcode, like SE1 7PB.' });
            } else if (error instanceof HttpError && error.status === 429) {
                bot({ text: 'That’s a lot of checks. Please try again in a minute.' });
            } else {
                failed();
            }
        } finally {
            setBusy(false);
        }
    };

    /** Phase 2: a free-text question goes to the AI, which may show dishes with Add buttons. */
    const askAi = async (text: string) => {
        let history = [...aiHistory, { role: 'user' as const, content: text }].slice(-12);

        // The conversation sent must start with the customer.
        while (history[0]?.role === 'assistant') {
            history = history.slice(1);
        }

        setBusy(true);

        try {
            const data = await postJson<{ reply: string; dishIds: number[]; limited: boolean }>(
                chat.ask.url(),
                { messages: history },
            );
            // The dishes the AI chose, in its order, as cards with Add buttons.
            const all = data.dishIds.length > 0 ? listed(await loadMenu()) : [];
            const shown = data.dishIds
                .map((id) => all.find((p) => p.dish.id === id))
                .filter((p): p is DishPick => Boolean(p));

            bot({
                text: data.reply,
                dishes: shown,
                chips: data.limited ? MAIN_CHIPS : undefined,
            });

            if (!data.limited) {
                setAiHistory([...history, { role: 'assistant', content: data.reply }]);
            }
        } catch (error) {
            if (error instanceof HttpError && error.status === 429) {
                bot({ text: 'You’re sending messages quickly. Please wait a minute, or use the buttons.', chips: MAIN_CHIPS });
            } else {
                failed();
            }
        } finally {
            setBusy(false);
        }
    };

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        const text = input.trim();

        if (!text || busy) {
            return;
        }

        setInput('');
        me(text);

        if (waitingFor === 'postcode') {
            setWaitingFor(null);
            await checkDelivery(findPostcode(text) ?? text);

            return;
        }

        const intent = intentFor(text);

        if (chatbotAi && ['search', 'allergens', 'halal'].includes(intent.kind)) {
            await askAi(text);

            return;
        }

        switch (intent.kind) {
            case 'greeting':
                bot({ text: 'Hello! What can I help you with?', chips: MAIN_CHIPS });

                return;
            case 'delivery':
                if (intent.postcode) {
                    await checkDelivery(intent.postcode);
                } else {
                    await run({ kind: 'delivery' });
                }

                return;
            case 'halal':
                bot({ text: 'Yes, all our meat is halal and made in-house.', chips: [{ label: 'Order food', action: { kind: 'order' } }] });

                return;
            case 'search': {
                setBusy(true);

                try {
                    const data = await loadMenu();
                    const found = search(data, intent.query);
                    bot(
                        found.length > 0
                            ? { text: 'Here’s what I found:', dishes: found, chips: [{ label: 'See all categories', action: { kind: 'order' } }] }
                            : {
                                  text: 'Sorry, I didn’t catch that. I can help with these:',
                                  chips: MAIN_CHIPS,
                                  links: [{ label: 'Ask our team', href: contact.url() }],
                              },
                    );
                } catch {
                    failed();
                } finally {
                    setBusy(false);
                }

                return;
            }
            default:
                await run({ kind: intent.kind } as Action);
        }
    };

    const choose = (pick: DishPick) => {
        countBefore.current = cart.count;
        closedDish.current = null;
        setOpenDish(pick.dish);
    };

    const closeDish = () => {
        closedDish.current = openDish;
        setOpenDish(null);
    };

    // The popup adds to the basket and closes in one go, so the new count only shows on the
    // next render: say what was added once it does.
    useEffect(() => {
        const dish = closedDish.current;

        if (dish && cart.count > countBefore.current) {
            closedDish.current = null;
            bot({
                text: `Added ${dish.name}. Your order: ${cart.count} ${cart.count === 1 ? 'item' : 'items'} · ${money(cart.subtotal)}.`,
                links: [{ label: 'Go to checkout', href: checkout.url() }],
                chips: [{ label: 'Add more', action: { kind: 'order' } }],
            });
        }
        // Only when the basket changes.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [cart.count]);

    const toggleSaved = (dish: Dish) => {
        if (!auth.user) {
            router.visit(login());

            return;
        }

        const isSaved = saved.includes(dish.id);
        setSaved(isSaved ? saved.filter((id) => id !== dish.id) : [...saved, dish.id]);
        const options = { preserveScroll: true, preserveState: true, only: ['favouriteIds'] };

        if (isSaved) {
            router.delete(unfavourite.url(dish.slug), options);
        } else {
            router.post(favourite.url(dish.slug), {}, options);
        }
    };

    return (
        <>
            {open && (
                <div
                    id="ember-chat"
                    role="dialog"
                    aria-labelledby="ember-chat-title"
                    onKeyDown={(e) => e.key === 'Escape' && !openDish && setOpen(false)}
                    className="fixed inset-0 z-40 flex flex-col overflow-hidden bg-ember-cream shadow-2xl sm:inset-auto sm:right-6 sm:bottom-24 sm:h-[min(620px,calc(100vh-130px))] sm:w-[390px] sm:rounded-[24px] sm:border sm:border-ember-line"
                >
                    <header className="flex items-center justify-between gap-3 bg-ember-charcoal px-5 py-4 text-ember-cream">
                        <div className="flex min-w-0 flex-col">
                            <h2 id="ember-chat-title" className="font-display text-xl font-semibold">
                                Ask Ember
                            </h2>
                            {status && (
                                <span className="flex items-center gap-1.5 text-xs text-[#CFC4B4]">
                                    <span
                                        aria-hidden="true"
                                        className={cn('size-2 rounded-full', status.open ? 'bg-[#7BC24A]' : 'bg-[#8A7E70]')}
                                    />
                                    {status.label}
                                </span>
                            )}
                        </div>
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            aria-label="Close chat"
                            className="flex size-11 cursor-pointer items-center justify-center rounded-full text-ember-cream hover:bg-white/10"
                        >
                            <X className="size-5" aria-hidden="true" />
                        </button>
                    </header>

                    {chatbotAi && (
                        <p className="border-b border-ember-line bg-ember-sand px-4 py-2 text-xs text-ember-text">
                            AI assistant. It can make mistakes, so please check allergens with our team.
                        </p>
                    )}

                    <div
                        ref={logRef}
                        aria-live="polite"
                        className="flex flex-1 flex-col gap-3 overflow-y-auto px-4 py-4"
                    >
                        {messages.map((m) =>
                            m.from === 'me' ? (
                                <p
                                    key={m.id}
                                    className="max-w-[85%] self-end rounded-[18px] rounded-br-md bg-ember-flame px-4 py-2.5 text-[15px] text-ember-charcoal"
                                >
                                    {m.text}
                                </p>
                            ) : (
                                <div key={m.id} className="flex max-w-[95%] flex-col gap-2 self-start">
                                    {m.text && (
                                        <div className="rounded-[18px] rounded-bl-md border border-ember-line bg-white px-4 py-2.5 text-[15px] leading-relaxed">
                                            <p>{m.text}</p>
                                            {m.lines?.map((line) => (
                                                <p key={line} className="text-ember-text">
                                                    {line}
                                                </p>
                                            ))}
                                        </div>
                                    )}
                                    {m.dishes?.map((pick) => (
                                        <DishCard
                                            key={pick.dish.id}
                                            pick={pick}
                                            blocked={menu ? blockedReason(menu, pick) : null}
                                            onChoose={() => choose(pick)}
                                        />
                                    ))}
                                    {m.orders?.map((o) => (
                                        <a
                                            key={o.number}
                                            href={o.url}
                                            className="flex flex-col gap-0.5 rounded-2xl border border-ember-line bg-white px-4 py-3 text-ember-charcoal no-underline hover:border-ember-flame"
                                        >
                                            <span className="flex items-center justify-between gap-2 font-bold">
                                                {o.number}
                                                <span
                                                    className={cn(
                                                        'rounded-full px-2.5 py-0.5 text-xs',
                                                        o.live ? 'bg-[#E3F0D6] text-ember-success' : 'bg-ember-sand text-ember-text',
                                                    )}
                                                >
                                                    {o.statusLabel}
                                                </span>
                                            </span>
                                            <span className="text-sm text-ember-text">{o.summary}</span>
                                            <span className="text-xs text-ember-caption">
                                                {o.when} · {money(o.total)}
                                            </span>
                                        </a>
                                    ))}
                                    {m.note && <p className="px-1 text-xs leading-normal text-ember-caption">{m.note}</p>}
                                    {(m.chips?.length || m.links?.length) ? (
                                        <div className="flex flex-wrap gap-2">
                                            {m.links?.map((l) => (
                                                <a
                                                    key={l.href + l.label}
                                                    href={l.href}
                                                    className="flex min-h-11 items-center gap-1.5 rounded-full bg-ember-charcoal px-4 text-sm font-bold text-ember-cream no-underline"
                                                >
                                                    {l.label}
                                                    <ArrowRight className="size-4" aria-hidden="true" />
                                                </a>
                                            ))}
                                            {m.chips?.map((c) => (
                                                <button
                                                    key={c.label}
                                                    type="button"
                                                    disabled={busy}
                                                    onClick={() => run(c.action, c.label)}
                                                    className="min-h-11 cursor-pointer rounded-full border border-[#DCCFBD] bg-white px-4 text-sm font-bold text-ember-charcoal hover:border-ember-flame disabled:opacity-60"
                                                >
                                                    {c.label}
                                                </button>
                                            ))}
                                        </div>
                                    ) : null}
                                </div>
                            ),
                        )}
                        {busy && (
                            <p className="self-start rounded-full bg-white px-4 py-2 text-sm text-ember-caption" aria-label="Thinking">
                                …
                            </p>
                        )}
                    </div>

                    <form onSubmit={submit} className="flex items-center gap-2 border-t border-ember-line bg-white p-3">
                        <label htmlFor="ember-chat-input" className="sr-only">
                            {waitingFor === 'postcode' ? 'Your postcode' : 'Type a message'}
                        </label>
                        <input
                            id="ember-chat-input"
                            ref={inputRef}
                            value={input}
                            onChange={(e) => setInput(e.target.value)}
                            maxLength={chatbotAi ? 1000 : 200}
                            autoComplete={waitingFor === 'postcode' ? 'postal-code' : 'off'}
                            placeholder={waitingFor === 'postcode' ? 'Your postcode, e.g. SE1 7PB' : chatbotAi ? 'Ask anything about our food…' : 'Type a dish or a question…'}
                            className="h-12 min-w-0 flex-1 rounded-full border border-[#DCCFBD] bg-ember-cream px-4 text-base outline-none focus:border-ember-flame"
                        />
                        <button
                            type="submit"
                            aria-label="Send"
                            disabled={busy || !input.trim()}
                            className="flex size-12 shrink-0 cursor-pointer items-center justify-center rounded-full bg-ember-flame text-ember-charcoal disabled:opacity-50"
                        >
                            <Send className="size-5" aria-hidden="true" />
                        </button>
                    </form>
                </div>
            )}

            <button
                type="button"
                onClick={() => setOpen(!open)}
                aria-expanded={open}
                aria-controls="ember-chat"
                className={cn(
                    'fixed right-4 z-40 flex h-14 cursor-pointer items-center gap-2 rounded-full bg-ember-charcoal px-5 font-bold text-ember-cream shadow-lg sm:right-6 sm:bottom-6',
                    // On phones the menu page shows an order bar at the bottom.
                    cart.count > 0 ? 'bottom-24' : 'bottom-4',
                    open && 'max-sm:hidden',
                )}
            >
                {open ? <X className="size-5" aria-hidden="true" /> : <MessageCircle className="size-5 text-ember-flame" aria-hidden="true" />}
                <span>{open ? 'Close' : 'Ask Ember'}</span>
            </button>

            <DishDialog
                dish={openDish}
                groups={menu?.optionGroups ?? {}}
                tagLabels={menu?.tags ?? {}}
                saved={openDish ? saved.includes(openDish.id) : false}
                onToggleSaved={() => openDish && toggleSaved(openDish)}
                onClose={closeDish}
            />
        </>
    );
}

function DishCard({
    pick,
    blocked,
    onChoose,
}: {
    pick: DishPick;
    blocked: string | null;
    onChoose: () => void;
}) {
    const { dish } = pick;

    return (
        <div className="flex items-center gap-3 rounded-2xl border border-ember-line bg-white p-2.5">
            {dish.image ? (
                <img src={dish.image} alt="" className="size-14 shrink-0 rounded-xl object-cover" />
            ) : (
                <span aria-hidden="true" className="size-14 shrink-0 rounded-xl bg-ember-sand" />
            )}
            <div className="flex min-w-0 flex-1 flex-col">
                <span className="truncate font-bold">{dish.name}</span>
                <span className="text-sm text-ember-text">
                    {money(dish.price)}
                    {dish.allergens.length > 0 && (
                        <span className="text-ember-caption"> · {dish.allergens.join(', ')}</span>
                    )}
                </span>
            </div>
            {blocked ? (
                <span className="shrink-0 rounded-full bg-ember-sand px-3 py-1.5 text-xs font-bold text-ember-text">
                    {blocked}
                </span>
            ) : (
                <button
                    type="button"
                    onClick={onChoose}
                    aria-label={`Add ${dish.name}`}
                    className="min-h-11 shrink-0 cursor-pointer rounded-full bg-ember-flame px-4 text-sm font-bold text-ember-charcoal"
                >
                    Add
                </button>
            )}
        </div>
    );
}
