import { print as printRoute } from '@/routes/staff/orders';

export type PrintKind = 'receipt' | 'ticket' | 'both';

/**
 * Prints an order's receipt and/or kitchen ticket without leaving the page: the print
 * page loads in a hidden frame and opens the printer window itself.
 */
export function printOrder(number: string, kind: PrintKind): void {
    const frame = document.createElement('iframe');
    frame.title = 'Printing';
    frame.setAttribute('aria-hidden', 'true');
    frame.style.cssText =
        'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden';
    frame.src = printRoute.url({ order: number, kind });
    document.body.appendChild(frame);
    // Long enough for the print window to be used; then tidy up.
    window.setTimeout(() => frame.remove(), 120000);
}

const AUTO_KEY = 'ember-house.auto-print';

/** What this device prints when an order is accepted. Each tablet decides for itself. */
export function autoPrint(): PrintKind | 'off' {
    const saved = window.localStorage.getItem(AUTO_KEY);

    return saved === 'receipt' || saved === 'ticket' || saved === 'both'
        ? saved
        : 'off';
}

export function setAutoPrint(kind: PrintKind | 'off'): void {
    window.localStorage.setItem(AUTO_KEY, kind);
}
