/**
 * The chat assistant's simple understanding of typed messages (phase 1, no AI).
 * Phase 2 replaces intentFor() with the AI; the answers stay the same.
 */

export type Intent =
    | { kind: 'hours' }
    | { kind: 'delivery'; postcode: string | null }
    | { kind: 'orders' }
    | { kind: 'booking' }
    | { kind: 'allergens' }
    | { kind: 'halal' }
    | { kind: 'contact' }
    | { kind: 'order' }
    | { kind: 'greeting' }
    | { kind: 'search'; query: string };

// A UK postcode ("SE1 7PB", "se17pb") or a 5-digit US ZIP.
const POSTCODE = /\b([A-Z]{1,2}\d[A-Z\d]?\s*\d[A-Z]{2}|\d{5})\b/i;

/** Finds a postcode in what the customer typed, tidied up ("se17pb" becomes "SE1 7PB"). */
export function findPostcode(text: string): string | null {
    const match = text.match(POSTCODE);

    if (!match) {
        return null;
    }

    const code = match[1].toUpperCase().replace(/\s+/g, '');

    return /^\d{5}$/.test(code) ? code : `${code.slice(0, -3)} ${code.slice(-3)}`;
}

/** What a typed message is about. Order matters: "my order" is not "order food". */
export function intentFor(text: string): Intent {
    const t = text.toLowerCase().trim();

    if (/^(hi|hello|hey|salam|assalam|good (morning|afternoon|evening))\b/.test(t)) {
        return { kind: 'greeting' };
    }

    if (/\b(my orders?|track|where('s| is) my|order status|delivered yet)\b/.test(t)) {
        return { kind: 'orders' };
    }

    if (/\b(deliver|delivery|postcode|post code|zip)\b/.test(t) || findPostcode(text)) {
        return { kind: 'delivery', postcode: findPostcode(text) };
    }

    if (/\b(open|opening|close|closing|closed|hours?|timings?|today)\b/.test(t)) {
        return { kind: 'hours' };
    }

    if (/\b(book|booking|table|reserv\w*)\b/.test(t)) {
        return { kind: 'booking' };
    }

    if (/\bhalal\b/.test(t)) {
        return { kind: 'halal' };
    }

    if (/\b(allerg\w*|gluten|nuts?|peanuts?|dairy|milk|eggs?|sesame|soy|celery|mustard|fish|shellfish|lupin|sulphites?|intoleran\w*)\b/.test(t)) {
        return { kind: 'allergens' };
    }

    if (/\b(phone|call|contact|email|address|where are you|location|parking)\b/.test(t)) {
        return { kind: 'contact' };
    }

    if (/^(menu|order|order food|food|hungry|eat)$/.test(t) || /\b(see the menu|show (me )?the menu|place an order)\b/.test(t)) {
        return { kind: 'order' };
    }

    return { kind: 'search', query: t };
}
