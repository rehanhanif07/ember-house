export type ServingWindow = {
    from: string | null;
    until: string | null;
    /** ISO weekdays, 1 = Monday … 7 = Sunday. Empty means every day. */
    days: number[];
};

export type Dish = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    price: number;
    compareAtPrice: number | null;
    image: string | null;
    prepMinutes: number | null;
    soldOut: boolean;
    /** False for deals shown only on the home page. */
    listed: boolean;
    /** What a deal contains, like "1× Ribs". */
    included: string[];
    tags: string[];
    allergens: string[];
    allergenNote: string | null;
    window: ServingWindow | null;
    availabilityLabel: string | null;
    optionGroupIds: number[];
};

export type MenuCategory = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    window: ServingWindow | null;
    dishes: Dish[];
};

export type OptionChoice = {
    id: number;
    name: string;
    note: string | null;
    price: number;
    isDefault: boolean;
    available: boolean;
};

export type OptionGroup = {
    id: number;
    title: string;
    hint: string | null;
    multiple: boolean;
    required: boolean;
    max: number | null;
    free: boolean;
    choices: OptionChoice[];
};

export type Ordering = {
    today: string;
    nowMinutes: number;
    /** First and last order time per day from today, in minutes. Null: no ordering that day. */
    days: ({ opens: number; last: number } | null)[];
    slots: { delivery: number; pickup: number };
    scheduleDays: number;
    scheduleLeadMinutes: number;
    asapLeadMinutes: number;
    /** With distance bands, the nearest band's fee. */
    deliveryFee: number;
    /** The fee depends on distance, so it's a "from" price. */
    deliveryFeeFrom: boolean;
    freeDeliveryOver: number;
    deliveryEta: string;
    pickupEta: string;
    /** The team has paused online ordering. */
    paused: boolean;
    windowMinutes: number;
    /** Full or paused window starts, one list per day from today. */
    closedWindows: number[][];
};

/** When the customer wants their food: null = as soon as possible. */
export type OrderTime = { dayOffset: number; minutes: number } | null;

/** Selected choice ids per option group. */
export type Selection = Record<number, number[]>;

const amountFormat = new Intl.NumberFormat('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

let currencySign = '$';

/** Set from the server on every page (Admin → Hours & delivery). */
export function setCurrencySign(sign: string | undefined): void {
    currencySign = sign?.trim() || '$';
}

export function currency(): string {
    return currencySign;
}

/** "$12.50", or "Rs 1,200.00": a sign made of letters gets a space. */
export function money(amount: number): string {
    const gap = /\p{L}$/u.test(currencySign) ? ' ' : '';

    return `${amount < 0 ? '-' : ''}${currencySign}${gap}${amountFormat.format(Math.abs(amount))}`;
}

export function toMinutes(time: string): number {
    const [h, m] = time.split(':').map((n) => parseInt(n, 10));

    return h * 60 + (m || 0);
}

export function formatMinutes(minutes: number): string {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    const suffix = h % 24 >= 12 ? 'pm' : 'am';

    return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${suffix}`;
}

/** Restaurant calendar date for a day offset from "today" (restaurant time). */
export function dateFor(today: string, dayOffset: number): Date {
    const [y, mo, d] = today.split('-').map((n) => parseInt(n, 10));

    return new Date(y, mo - 1, d + dayOffset);
}

export function isoWeekday(date: Date): number {
    return date.getDay() === 0 ? 7 : date.getDay();
}

export function dayLabel(today: string, dayOffset: number): string {
    if (dayOffset === 0) {
        return 'Today';
    }

    if (dayOffset === 1) {
        return 'Tomorrow';
    }

    return dateFor(today, dayOffset).toLocaleDateString('en-US', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
    });
}

/** The moment the menu is matched against: chosen slot, or now plus the ASAP lead time. */
export function orderContext(
    ordering: Ordering,
    time: OrderTime,
): { weekday: number; minutes: number } {
    if (time) {
        return {
            weekday: isoWeekday(dateFor(ordering.today, time.dayOffset)),
            minutes: time.minutes,
        };
    }

    return {
        weekday: isoWeekday(dateFor(ordering.today, 0)),
        minutes: Math.max(
            ordering.days[0]?.opens ?? 0,
            ordering.nowMinutes + ordering.asapLeadMinutes,
        ),
    };
}

export function inWindow(
    window: ServingWindow | null,
    at: { weekday: number; minutes: number },
): boolean {
    if (!window) {
        return true;
    }

    if (window.days.length > 0 && !window.days.includes(at.weekday)) {
        return false;
    }

    const start = window.from ? toMinutes(window.from) : 0;
    const end = window.until ? toMinutes(window.until) : 24 * 60;

    return at.minutes >= start && at.minutes < end;
}

/** Matches OrderTiming::ASAP_GRACE_MINUTES on the server. */
const ASAP_GRACE_MINUTES = 15;

/** Why ASAP orders can't be placed right now, or null when they can. */
export function asapBlocked(ordering: Ordering): string | null {
    const today = ordering.days[0];

    if (!today) {
        return 'We’re not taking orders today. Pick another day to order ahead.';
    }

    if (ordering.nowMinutes < today.opens) {
        return `We open at ${formatMinutes(today.opens)}. Pick a time to order ahead.`;
    }

    const earliest = ordering.nowMinutes + ordering.asapLeadMinutes;

    return earliest > today.last + ASAP_GRACE_MINUTES
        ? 'We’ve stopped taking orders for today. Pick a time to order ahead.'
        : null;
}

/** Time slots customers can schedule for on a given day. */
export function slotsFor(
    ordering: Ordering,
    dayOffset: number,
    mode: 'delivery' | 'pickup',
): number[] {
    const hours = ordering.days[dayOffset];

    if (!hours) {
        return [];
    }

    const step = ordering.slots[mode];
    // Today's slots also need enough notice. Notice can run past midnight too.
    const earliest = Math.max(
        hours.opens,
        ordering.nowMinutes + ordering.scheduleLeadMinutes - dayOffset * 1440,
    );
    const slots: number[] = [];

    for (
        let m = Math.ceil(earliest / step) * step;
        m <= hours.last;
        m += step
    ) {
        const window =
            Math.floor(m / ordering.windowMinutes) * ordering.windowMinutes;

        if (!ordering.closedWindows[dayOffset]?.includes(window)) {
            slots.push(m);
        }
    }

    return slots;
}

export function defaultSelection(groups: OptionGroup[]): Selection {
    const selection: Selection = {};

    for (const group of groups) {
        const defaults = group.choices
            .filter((c) => c.isDefault && c.available)
            .map((c) => c.id);
        selection[group.id] = group.multiple ? defaults : defaults.slice(0, 1);
    }

    return selection;
}

export type PricedSelection = {
    unit: number;
    /** Short description of what was chosen, e.g. "Double patty · Extra cheddar · No onion". */
    parts: string[];
    missing: OptionGroup[];
};

export function priceSelection(
    dish: Dish,
    groups: OptionGroup[],
    selection: Selection,
): PricedSelection {
    let extra = 0;
    const parts: string[] = [];
    const missing: OptionGroup[] = [];

    for (const group of groups) {
        const chosen = group.choices.filter((c) =>
            (selection[group.id] ?? []).includes(c.id),
        );

        if (group.required && chosen.length === 0) {
            missing.push(group);
        }

        for (const choice of chosen) {
            if (!group.free) {
                extra += choice.price;
            }

            // "Regular" style defaults that cost nothing go without saying.
            if (!(choice.isDefault && choice.price === 0 && !group.free)) {
                parts.push(choice.name);
            }
        }
    }

    return {
        unit: Math.round((dish.price + extra) * 100) / 100,
        parts,
        missing,
    };
}

export function hasPricedOptions(groups: OptionGroup[]): boolean {
    return groups.some((g) => !g.free && g.choices.some((c) => c.price > 0));
}

export function matchesSearch(
    dish: Dish,
    query: string,
    tagLabels: Record<string, string>,
): boolean {
    const q = query.trim().toLowerCase();

    if (!q) {
        return true;
    }

    const haystack = [
        dish.name,
        dish.description ?? '',
        ...dish.tags.map((t) => tagLabels[t] ?? t),
    ]
        .join(' ')
        .toLowerCase();

    return haystack.includes(q);
}
