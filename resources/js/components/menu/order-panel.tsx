import { Link } from '@inertiajs/react';
import { ArrowRight, Clock, Minus, Plus, ShoppingBag } from 'lucide-react';
import { useCart } from '@/lib/cart';
import { checkout } from '@/routes';
import type { Ordering } from '@/lib/menu';
import { asapBlocked, money } from '@/lib/menu';
import { cn } from '@/lib/utils';

export function OrderPanel({
    ordering,
    orderingLabel,
}: {
    ordering: Ordering;
    orderingLabel: string;
}) {
    const { lines, count, subtotal, mode, setMode, changeQty } = useCart();
    const delivery = mode === 'delivery';
    const freeDelivery = subtotal >= ordering.freeDeliveryOver;
    const fee =
        delivery && count > 0 && !freeDelivery ? ordering.deliveryFee : 0;
    const progress = Math.min(
        100,
        Math.round((subtotal / ordering.freeDeliveryOver) * 100),
    );

    return (
        <aside
            id="order"
            aria-label="Your order"
            className="flex w-full scroll-mt-24 flex-col gap-[18px] rounded-[28px] border border-ember-line bg-white p-6 lg:max-h-[calc(100vh-7rem)] lg:[scrollbar-width:thin] lg:overflow-y-auto lg:overscroll-contain lg:p-7 [&>*]:shrink-0"
        >
            <div className="flex items-center justify-between">
                <h2 className="font-display text-[26px] font-semibold">
                    Your order
                </h2>
                <span className="rounded-full bg-ember-charcoal px-3 py-1 text-[13px] font-bold text-ember-gold">
                    {count} {count === 1 ? 'item' : 'items'}
                </span>
            </div>

            <span className="flex items-center gap-2 text-sm text-ember-text">
                <Clock
                    className="size-4 text-ember-link"
                    strokeWidth={2.2}
                    aria-hidden="true"
                />
                For:{' '}
                <strong className="text-ember-charcoal">{orderingLabel}</strong>
            </span>

            <div
                role="group"
                aria-label="Order type"
                className="grid grid-cols-2 rounded-full bg-ember-cream p-1"
            >
                {(['delivery', 'pickup'] as const).map((m) => (
                    <button
                        key={m}
                        type="button"
                        aria-pressed={mode === m}
                        onClick={() => setMode(m)}
                        className={cn(
                            'h-11 cursor-pointer rounded-full text-sm font-bold capitalize',
                            mode === m
                                ? 'bg-ember-charcoal text-ember-cream'
                                : 'bg-transparent text-ember-text',
                        )}
                    >
                        {m}
                    </button>
                ))}
            </div>

            {count === 0 ? (
                <div className="flex flex-col items-center gap-2.5 rounded-[20px] border-[1.5px] border-dashed border-[#DCCFBD] px-2 py-7 text-center">
                    <ShoppingBag
                        className="size-10 text-ember-link"
                        strokeWidth={1.5}
                        aria-hidden="true"
                    />
                    <span className="font-bold">Your bag is empty</span>
                    <span className="text-sm text-ember-text">
                        Add a dish from the menu to get started.
                    </span>
                </div>
            ) : (
                <ul className="flex flex-col gap-3">
                    {lines.map((line) => (
                        <li
                            key={line.key}
                            className="flex flex-col gap-2 border-b border-[#F0E6D8] pb-3"
                        >
                            <div className="flex items-start gap-2.5">
                                <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span className="text-[15px] font-bold">
                                        {line.name}
                                    </span>
                                    {line.detail && (
                                        <span className="text-xs leading-[1.45] text-ember-caption">
                                            {line.detail}
                                        </span>
                                    )}
                                </span>
                                <span className="text-[15px] font-bold">
                                    {money(line.unit * line.qty)}
                                </span>
                            </div>
                            <div className="flex items-center gap-1 self-start rounded-full border border-[#DCCFBD] p-0.5">
                                <button
                                    type="button"
                                    onClick={() => changeQty(line.key, -1)}
                                    aria-label={
                                        line.qty === 1
                                            ? `Remove ${line.name}`
                                            : `Remove one ${line.name}`
                                    }
                                    className="flex size-8 cursor-pointer items-center justify-center rounded-full bg-ember-cream"
                                >
                                    <Minus
                                        className="size-3"
                                        strokeWidth={3}
                                        aria-hidden="true"
                                    />
                                </button>
                                <span
                                    className="min-w-[22px] text-center text-sm font-bold"
                                    aria-live="polite"
                                >
                                    {line.qty}
                                </span>
                                <button
                                    type="button"
                                    onClick={() => changeQty(line.key, 1)}
                                    aria-label={`Add one more ${line.name}`}
                                    className="flex size-8 cursor-pointer items-center justify-center rounded-full bg-ember-charcoal text-ember-cream"
                                >
                                    <Plus
                                        className="size-3"
                                        strokeWidth={3}
                                        aria-hidden="true"
                                    />
                                </button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}

            <div className="flex flex-col gap-2 border-t border-dashed border-[#DCCFBD] pt-4 text-[15px]">
                <div className="flex justify-between text-ember-text">
                    <span>Subtotal</span>
                    <span>{money(subtotal)}</span>
                </div>
                <div className="flex justify-between text-ember-text">
                    <span>{delivery ? 'Delivery' : 'Pickup'}</span>
                    <span>
                        {!delivery
                            ? 'Free'
                            : count === 0
                              ? '—'
                              : freeDelivery
                                ? 'Free'
                                : `${ordering.deliveryFeeFrom ? 'from ' : ''}${money(fee)}`}
                    </span>
                </div>
                <div className="mt-1.5 flex justify-between text-xl font-bold">
                    <span>Total</span>
                    <span className="font-display">
                        {money(subtotal + fee)}
                    </span>
                </div>
            </div>

            {delivery && count > 0 && !freeDelivery && (
                <div className="flex flex-col gap-2">
                    <span className="text-[13px] text-ember-text">
                        Add{' '}
                        <strong className="text-ember-charcoal">
                            {money(ordering.freeDeliveryOver - subtotal)}
                        </strong>{' '}
                        more for free delivery
                    </span>
                    <div className="h-2 overflow-hidden rounded-full bg-ember-sand">
                        <div
                            className="h-full rounded-full bg-ember-flame transition-[width]"
                            style={{ width: `${progress}%` }}
                        />
                    </div>
                </div>
            )}

            {count > 0 ? (
                <Link
                    href={checkout()}
                    className="flex h-14 items-center justify-center gap-2.5 rounded-full bg-ember-flame text-base font-bold text-ember-charcoal"
                >
                    Go to checkout
                    <ArrowRight
                        className="size-[18px]"
                        strokeWidth={2.2}
                        aria-hidden="true"
                    />
                </Link>
            ) : (
                <span
                    aria-disabled="true"
                    className="flex h-14 cursor-not-allowed items-center justify-center gap-2.5 rounded-full bg-ember-flame text-base font-bold text-ember-charcoal opacity-50"
                >
                    Go to checkout
                    <ArrowRight
                        className="size-[18px]"
                        strokeWidth={2.2}
                        aria-hidden="true"
                    />
                </span>
            )}
            <span className="text-center text-[13px] text-ember-caption">
                Free delivery on orders over {money(ordering.freeDeliveryOver)}
                {!asapBlocked(ordering) &&
                    (delivery
                        ? ` · Delivery in about ${ordering.deliveryEta}`
                        : ` · Ready in about ${ordering.pickupEta}`)}
            </span>
        </aside>
    );
}
