import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const TAG_STYLES: Record<string, string> = {
    veg: 'bg-[#E3F0D8] text-ember-success',
    spicy: 'bg-[#FBE3D6] text-[#8F3212]',
    pick: 'bg-ember-charcoal text-ember-gold',
    best: 'bg-[#FBEBD0] text-[#7A4B06]',
    deal: 'bg-ember-flame text-ember-charcoal',
};

export function TagPill({
    tag,
    label,
    className,
}: {
    tag: string;
    label: string;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'rounded-full px-2.5 py-1 text-xs font-bold',
                TAG_STYLES[tag] ?? 'bg-ember-sand text-ember-text',
                className,
            )}
        >
            {label}
        </span>
    );
}

/** Small rounded status label, e.g. "Dinner only · from 5 pm" or "Sold out today". */
export function NotePill({
    tone,
    children,
}: {
    tone: 'info' | 'warn';
    children: ReactNode;
}) {
    return (
        <span
            className={cn(
                'self-start rounded-full px-2.5 py-1 text-xs font-bold',
                tone === 'warn'
                    ? 'bg-[#FBE3D6] text-[#7A1F15]'
                    : 'bg-[#FBEBD0] text-[#7A4B06]',
            )}
        >
            {children}
        </span>
    );
}
