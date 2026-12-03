import * as DialogPrimitive from '@radix-ui/react-dialog';
import { Minus, Plus, X } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { HeartButton } from '@/components/menu/heart-button';
import { TagPill } from '@/components/menu/tag-pill';
import { useCart } from '@/lib/cart';
import type { Dish, OptionGroup, Selection } from '@/lib/menu';
import {
    defaultSelection,
    hasPricedOptions,
    money,
    priceSelection,
} from '@/lib/menu';
import { cn } from '@/lib/utils';

type Props = {
    dish: Dish | null;
    groups: Record<number, OptionGroup>;
    tagLabels: Record<string, string>;
    saved: boolean;
    onToggleSaved: () => void;
    onClose: () => void;
};

export function DishDialog({
    dish,
    groups,
    tagLabels,
    saved,
    onToggleSaved,
    onClose,
}: Props) {
    return (
        <DialogPrimitive.Root
            open={dish !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-[rgba(20,18,16,0.74)] data-[state=open]:animate-in data-[state=open]:fade-in-0" />
                {dish && (
                    <DishDialogBody
                        key={dish.id}
                        dish={dish}
                        groups={dish.optionGroupIds
                            .map((id) => groups[id])
                            .filter(Boolean)}
                        tagLabels={tagLabels}
                        saved={saved}
                        onToggleSaved={onToggleSaved}
                        onClose={onClose}
                    />
                )}
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}

function DishDialogBody({
    dish,
    groups,
    tagLabels,
    saved,
    onToggleSaved,
    onClose,
}: Omit<Props, 'dish' | 'groups'> & { dish: Dish; groups: OptionGroup[] }) {
    const { add } = useCart();
    const [selection, setSelection] = useState<Selection>(() =>
        defaultSelection(groups),
    );
    const [qty, setQty] = useState(1);
    const [note, setNote] = useState('');
    const [tried, setTried] = useState(false);
    const groupRefs = useRef<Record<number, HTMLFieldSetElement | null>>({});

    const priced = useMemo(
        () => priceSelection(dish, groups, selection),
        [dish, groups, selection],
    );
    const ready = priced.missing.length === 0;
    const requiredCount = groups.filter((g) => g.required).length;
    const requiredDone = requiredCount - priced.missing.length;

    const toggle = (group: OptionGroup, choiceId: number) => {
        setSelection((current) => {
            const chosen = current[group.id] ?? [];

            if (!group.multiple) {
                return { ...current, [group.id]: [choiceId] };
            }

            if (chosen.includes(choiceId)) {
                return {
                    ...current,
                    [group.id]: chosen.filter((id) => id !== choiceId),
                };
            }

            if (group.max && chosen.length >= group.max) {
                return current;
            }

            return { ...current, [group.id]: [...chosen, choiceId] };
        });
    };

    const submit = () => {
        if (!ready) {
            setTried(true);
            groupRefs.current[priced.missing[0].id]?.scrollIntoView({
                behavior: 'smooth',
                block: 'center',
            });

            return;
        }

        const trimmed = note.trim();

        add({
            dishId: dish.id,
            slug: dish.slug,
            name: dish.name,
            image: dish.image,
            unit: priced.unit,
            qty,
            choiceIds: Object.values(selection).flat(),
            note: trimmed,
            detail: [
                ...priced.parts,
                ...(trimmed ? [`Note: ${trimmed}`] : []),
            ].join(' · '),
        });
        onClose();
    };

    const missingTitle = priced.missing[0]?.title.replace(
        /^choose\s+(your\s+|a\s+|an\s+)?/i,
        '',
    );
    const allergens =
        dish.allergenNote ??
        (dish.allergens.length
            ? `Contains ${dish.allergens.join(', ').toLowerCase()}.`
            : 'No major allergens listed. Ask us if you’re unsure.');

    return (
        <DialogPrimitive.Content
            aria-describedby={undefined}
            className={cn(
                'fixed inset-0 z-[51] flex flex-col overflow-y-auto bg-ember-cream text-ember-charcoal outline-none',
                'md:inset-auto md:top-1/2 md:left-1/2 md:h-[min(820px,calc(100vh-48px))] md:w-[min(1080px,calc(100%-48px))] md:-translate-x-1/2 md:-translate-y-1/2 md:flex-row md:overflow-hidden md:rounded-[32px]',
                'data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95',
            )}
        >
            {/* Photo and story */}
            <div className="flex shrink-0 flex-col bg-white md:w-[420px] md:overflow-y-auto md:border-r md:border-ember-line">
                <div className="relative h-[230px] shrink-0 bg-ember-sand md:h-[360px]">
                    {dish.image ? (
                        <img
                            src={dish.image}
                            alt={dish.name}
                            className="block size-full object-cover"
                        />
                    ) : (
                        <div
                            aria-hidden="true"
                            className="flex size-full items-center justify-center"
                        >
                            <AppLogoIcon className="size-[72px] text-ember-link" />
                        </div>
                    )}
                    <div className="absolute top-[18px] left-[18px] flex flex-wrap gap-1.5">
                        {dish.tags.map((tag) => (
                            <TagPill
                                key={tag}
                                tag={tag}
                                label={tagLabels[tag] ?? tag}
                            />
                        ))}
                    </div>
                    <DialogPrimitive.Close
                        aria-label="Close"
                        className="absolute top-4 right-4 flex size-11 items-center justify-center rounded-full bg-white/95 text-ember-charcoal md:hidden"
                    >
                        <X className="size-[18px]" strokeWidth={2.4} />
                    </DialogPrimitive.Close>
                </div>
                <div className="flex grow flex-col gap-3 px-5 pt-6 pb-6 md:px-[30px] md:pb-[30px]">
                    <div className="flex items-start justify-between gap-3">
                        <DialogPrimitive.Title className="font-display text-[28px] leading-[1.1] font-semibold md:text-[32px]">
                            {dish.name}
                        </DialogPrimitive.Title>
                        <HeartButton
                            name={dish.name}
                            saved={saved}
                            onToggle={onToggleSaved}
                            variant="pill"
                        />
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <span className="font-display text-2xl font-semibold text-ember-link">
                            {hasPricedOptions(groups) ? 'from ' : ''}
                            {money(dish.price)}
                        </span>
                        {dish.prepMinutes && (
                            <span className="text-[13px] text-ember-text">
                                · Ready in {dish.prepMinutes} min
                            </span>
                        )}
                    </div>
                    {dish.description && (
                        <p className="text-[15px] leading-relaxed text-ember-text">
                            {dish.description}
                        </p>
                    )}
                    {dish.included.length > 0 && (
                        <div className="flex flex-col gap-1.5 text-[15px]">
                            <span className="font-bold">In this deal</span>
                            <ul className="flex flex-col gap-1 text-ember-text">
                                {dish.included.map((item) => (
                                    <li key={item}>{item}</li>
                                ))}
                            </ul>
                        </div>
                    )}
                    <div className="mt-auto flex flex-col gap-1.5 rounded-2xl bg-ember-cream px-4 py-3.5 text-[13px] text-ember-text">
                        <span className="font-bold text-ember-charcoal">
                            Allergens
                        </span>
                        <span>{allergens}</span>
                    </div>
                </div>
            </div>

            {/* Choices */}
            <div className="flex min-w-0 flex-1 flex-col md:min-h-0">
                <div className="flex items-center justify-between border-b border-[#E4D8C6] py-4 pr-6 pl-5 md:pt-5 md:pl-[30px]">
                    <div className="flex flex-col gap-0.5">
                        <span className="text-lg font-bold">Make it yours</span>
                        <span className="text-[13px] text-ember-text">
                            {requiredCount
                                ? `${requiredDone} of ${requiredCount} required choices made`
                                : groups.length
                                  ? 'All options are optional'
                                  : 'Nothing to choose, just add it'}
                        </span>
                    </div>
                    <DialogPrimitive.Close
                        aria-label="Close"
                        className="hidden size-12 cursor-pointer items-center justify-center rounded-full border border-[#DCCFBD] bg-white md:flex"
                    >
                        <X className="size-[18px]" strokeWidth={2.4} />
                    </DialogPrimitive.Close>
                </div>

                <div className="flex flex-col gap-[26px] px-5 pt-[22px] pb-[30px] md:flex-1 md:overflow-y-auto md:px-[30px]">
                    {groups.map((group) => {
                        const chosen = selection[group.id] ?? [];
                        const atMax =
                            group.multiple &&
                            !!group.max &&
                            chosen.length >= group.max;
                        const showError =
                            tried && group.required && chosen.length === 0;

                        return (
                            <fieldset
                                key={group.id}
                                ref={(el) => {
                                    groupRefs.current[group.id] = el;
                                }}
                                className={cn(
                                    'flex min-w-0 flex-col rounded-[20px]',
                                    showError &&
                                        'border-[1.5px] border-ember-danger p-4',
                                )}
                            >
                                <legend className="mb-1 w-full p-0">
                                    <span className="flex w-full items-center justify-between gap-3">
                                        <span className="font-display text-[21px] font-semibold">
                                            {group.title}
                                        </span>
                                        <GroupBadge
                                            group={group}
                                            chosenCount={chosen.length}
                                            showError={showError}
                                        />
                                    </span>
                                </legend>
                                {group.hint && (
                                    <span className="mb-2 text-[13px] text-ember-text">
                                        {group.hint}
                                    </span>
                                )}
                                {showError && (
                                    <span
                                        role="alert"
                                        className="mb-1.5 text-[13px] font-bold text-ember-danger"
                                    >
                                        Please choose an option to continue.
                                    </span>
                                )}
                                <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                    {group.choices.map((choice) => {
                                        const on = chosen.includes(choice.id);
                                        const disabled =
                                            !choice.available || (!on && atMax);
                                        const priceLabel = !choice.available
                                            ? 'Sold out'
                                            : group.free
                                              ? ''
                                              : choice.price > 0
                                                ? `+${money(choice.price)}`
                                                : group.required
                                                  ? 'Included'
                                                  : '';

                                        return (
                                            <label
                                                key={choice.id}
                                                className={cn(
                                                    'flex min-h-14 items-center gap-3 rounded-2xl border-[1.5px] px-3.5 py-2.5 transition-colors',
                                                    on
                                                        ? 'border-ember-flame bg-[#FFF4EC]'
                                                        : 'border-[#E4D8C6] bg-white',
                                                    disabled
                                                        ? 'cursor-not-allowed opacity-50'
                                                        : 'cursor-pointer hover:border-ember-charcoal',
                                                )}
                                            >
                                                <input
                                                    type={
                                                        group.multiple
                                                            ? 'checkbox'
                                                            : 'radio'
                                                    }
                                                    name={`group-${group.id}`}
                                                    checked={on}
                                                    disabled={disabled}
                                                    onChange={() =>
                                                        toggle(group, choice.id)
                                                    }
                                                    className="m-0 size-5 shrink-0 cursor-pointer accent-ember-flame"
                                                />
                                                <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                                                    <span className="text-[15px] font-medium">
                                                        {choice.name}
                                                    </span>
                                                    {choice.note && (
                                                        <span className="text-xs text-ember-caption">
                                                            {choice.note}
                                                        </span>
                                                    )}
                                                </span>
                                                {priceLabel && (
                                                    <span className="text-sm font-bold whitespace-nowrap text-ember-text">
                                                        {priceLabel}
                                                    </span>
                                                )}
                                            </label>
                                        );
                                    })}
                                </div>
                            </fieldset>
                        );
                    })}

                    <label className="flex flex-col gap-2">
                        <span className="font-display text-[21px] font-semibold">
                            Special instructions
                        </span>
                        <span className="text-[13px] text-ember-text">
                            Allergies or requests for the kitchen.
                        </span>
                        <textarea
                            value={note}
                            onChange={(e) =>
                                setNote(e.target.value.slice(0, 200))
                            }
                            maxLength={200}
                            rows={3}
                            placeholder="Sauce on the side, extra crispy"
                            className="resize-none rounded-2xl border border-[#D9CCB9] bg-white px-4 py-3.5 text-[15px]"
                        />
                    </label>
                </div>

                <div className="sticky bottom-0 flex flex-col gap-2.5 border-t border-[#E4D8C6] bg-white pt-4 pr-5 pb-5 pl-5 md:static md:pr-6 md:pl-[30px]">
                    {priced.parts.length > 0 && (
                        <span className="truncate text-[13px] text-ember-text">
                            <strong className="text-ember-charcoal">
                                Your choices:
                            </strong>{' '}
                            {priced.parts.join(' · ')}
                        </span>
                    )}
                    <div className="flex items-center gap-3.5">
                        <div
                            role="group"
                            aria-label="Quantity"
                            className="flex h-14 items-center gap-1 rounded-full border-[1.5px] border-[#DCCFBD] p-1"
                        >
                            <button
                                type="button"
                                onClick={() => setQty(Math.max(1, qty - 1))}
                                aria-label="Decrease quantity"
                                className="flex size-11 cursor-pointer items-center justify-center rounded-full bg-ember-cream"
                            >
                                <Minus
                                    className="size-4"
                                    strokeWidth={2.6}
                                    aria-hidden="true"
                                />
                            </button>
                            <span
                                aria-live="polite"
                                className="min-w-[30px] text-center text-[17px] font-bold"
                            >
                                {qty}
                            </span>
                            <button
                                type="button"
                                onClick={() => setQty(Math.min(20, qty + 1))}
                                aria-label="Increase quantity"
                                className="flex size-11 cursor-pointer items-center justify-center rounded-full bg-ember-charcoal text-ember-cream"
                            >
                                <Plus
                                    className="size-4"
                                    strokeWidth={2.6}
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                        <button
                            type="button"
                            onClick={submit}
                            className={cn(
                                'flex h-14 min-w-0 flex-1 cursor-pointer items-center justify-between gap-2.5 rounded-full px-5 text-base font-bold sm:px-[22px]',
                                ready
                                    ? 'bg-ember-flame text-ember-charcoal'
                                    : 'bg-ember-charcoal text-ember-cream',
                            )}
                        >
                            <span className="truncate">
                                {ready
                                    ? `Add ${qty}`
                                    : `Choose ${missingTitle}`}
                                <span className="hidden sm:inline">
                                    {ready ? ' to order' : ' to continue'}
                                </span>
                            </span>
                            <span
                                className={cn(
                                    'font-display text-xl',
                                    !ready && 'hidden sm:inline',
                                )}
                            >
                                {money(priced.unit * qty)}
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </DialogPrimitive.Content>
    );
}

function GroupBadge({
    group,
    chosenCount,
    showError,
}: {
    group: OptionGroup;
    chosenCount: number;
    showError: boolean;
}) {
    const base = 'rounded-full px-3 py-1 text-xs font-bold whitespace-nowrap';

    if (group.required && chosenCount > 0) {
        return (
            <span className={cn(base, 'bg-[#E3F0D8] text-ember-success')}>
                ✓ Done
            </span>
        );
    }

    if (group.required) {
        return (
            <span
                className={cn(
                    base,
                    showError
                        ? 'bg-ember-danger text-white'
                        : 'bg-ember-charcoal text-ember-gold',
                )}
            >
                Required
            </span>
        );
    }

    if (group.multiple && chosenCount > 0) {
        return (
            <span className={cn(base, 'bg-[#FBE3D6] text-[#8F3212]')}>
                {chosenCount}
                {group.max ? ` of ${group.max}` : ''} selected
            </span>
        );
    }

    return (
        <span className={cn(base, 'bg-ember-sand text-ember-text')}>
            Optional
        </span>
    );
}
