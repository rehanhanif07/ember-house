import { Plus } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { HeartButton } from '@/components/menu/heart-button';
import { NotePill, TagPill } from '@/components/menu/tag-pill';
import type { Dish } from '@/lib/menu';
import { money } from '@/lib/menu';
import { cn } from '@/lib/utils';

type Props = {
    dish: Dish;
    tagLabels: Record<string, string>;
    /** Why it can't be ordered for the chosen time, if it can't. */
    unavailableNote: string | null;
    inOrder: number;
    saved: boolean;
    onToggleSaved: () => void;
    onOpen: () => void;
};

export function DishRow({
    dish,
    tagLabels,
    unavailableNote,
    inOrder,
    saved,
    onToggleSaved,
    onOpen,
}: Props) {
    const blocked = dish.soldOut || unavailableNote !== null;
    const buttonLabel = dish.soldOut
        ? 'Sold out'
        : unavailableNote
          ? 'Not available'
          : inOrder > 0
            ? 'Add another'
            : 'Add';

    return (
        <article className="flex items-start gap-4 rounded-[20px] border-b border-dashed border-[#DCCFBD] p-3 transition-colors hover:bg-white sm:items-center sm:gap-5 sm:p-4">
            {dish.image ? (
                <button
                    type="button"
                    onClick={onOpen}
                    disabled={blocked}
                    aria-label={`View ${dish.name}`}
                    className="shrink-0 cursor-pointer rounded-[18px] disabled:cursor-default"
                >
                    <img
                        src={dish.image}
                        alt=""
                        loading="lazy"
                        className={cn(
                            'block size-20 rounded-[18px] object-cover sm:size-28',
                            blocked && 'opacity-60 grayscale-[40%]',
                        )}
                    />
                </button>
            ) : (
                <div
                    aria-hidden="true"
                    className="flex size-20 shrink-0 items-center justify-center rounded-[18px] bg-ember-sand sm:size-28"
                >
                    <AppLogoIcon className="size-9 text-ember-link" />
                </div>
            )}

            <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                <div className="flex items-baseline gap-2.5">
                    <h3 className="font-display text-lg leading-tight font-semibold sm:text-[22px]">
                        {dish.name}
                    </h3>
                    <span
                        aria-hidden="true"
                        className="hidden min-w-6 flex-1 -translate-y-[5px] border-b-2 border-dotted border-[#CDBFAB] sm:block"
                    />
                    <span className="ml-auto font-display text-lg font-semibold whitespace-nowrap text-ember-link sm:ml-0 sm:text-[22px]">
                        {money(dish.price)}
                    </span>
                    <span className="hidden self-center sm:block">
                        <HeartButton
                            name={dish.name}
                            saved={saved}
                            onToggle={onToggleSaved}
                        />
                    </span>
                </div>

                {dish.description && (
                    <p className="text-[15px] leading-normal text-ember-text">
                        {dish.description}
                    </p>
                )}

                {dish.soldOut ? (
                    <NotePill tone="warn">Sold out today</NotePill>
                ) : unavailableNote ? (
                    <NotePill tone="warn">{unavailableNote}</NotePill>
                ) : (
                    dish.availabilityLabel && (
                        <NotePill tone="info">
                            {dish.availabilityLabel}
                        </NotePill>
                    )
                )}

                <div className="mt-1 flex flex-wrap items-center justify-between gap-2.5">
                    <div className="flex flex-wrap gap-1.5">
                        {dish.tags.map((tag) => (
                            <TagPill
                                key={tag}
                                tag={tag}
                                label={tagLabels[tag] ?? tag}
                            />
                        ))}
                    </div>
                    <div className="flex items-center gap-2.5">
                        <span className="sm:hidden">
                            <HeartButton
                                name={dish.name}
                                saved={saved}
                                onToggle={onToggleSaved}
                            />
                        </span>
                        {inOrder > 0 && (
                            <span className="rounded-full bg-[#FBE3D6] px-2.5 py-1 text-xs font-bold text-[#8F3212]">
                                {inOrder} in order
                            </span>
                        )}
                        <button
                            type="button"
                            onClick={onOpen}
                            disabled={blocked}
                            aria-label={
                                blocked
                                    ? `${dish.name}: ${buttonLabel}`
                                    : `Choose options for ${dish.name}`
                            }
                            className={cn(
                                'flex h-11 cursor-pointer items-center gap-1.5 rounded-full border-[1.5px] pr-[18px] pl-3.5 text-sm font-bold transition-colors',
                                blocked
                                    ? 'cursor-not-allowed border-[#DCCFBD] bg-[#F0E8DC] text-ember-caption'
                                    : inOrder > 0
                                      ? 'border-ember-charcoal bg-ember-charcoal text-ember-cream'
                                      : 'border-ember-charcoal bg-transparent text-ember-charcoal hover:bg-ember-charcoal hover:text-ember-cream',
                            )}
                        >
                            {!blocked && (
                                <Plus
                                    className="size-4"
                                    strokeWidth={2.6}
                                    aria-hidden="true"
                                />
                            )}
                            {buttonLabel}
                        </button>
                    </div>
                </div>
            </div>
        </article>
    );
}
