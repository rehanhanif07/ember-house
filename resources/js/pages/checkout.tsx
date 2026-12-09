import { Head, Link, router } from '@inertiajs/react';
import { Check, Minus, Plus } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { PromoCelebration } from '@/components/checkout/confetti';
import { useInitials } from '@/hooks/use-initials';
import { useCart } from '@/lib/cart';
import type { ClubCard } from '@/lib/club';
import { HttpError, postJson } from '@/lib/http';
import type { Ordering, OrderTime } from '@/lib/menu';
import {
    asapBlocked,
    dateFor,
    dayLabel,
    formatMinutes,
    money,
    slotsFor,
} from '@/lib/menu';
import { AddressSuggest } from '@/components/site/address-suggest';
import { LocationPicker } from '@/components/site/location-picker';
import type { MapPin } from '@/components/site/restaurant-map';
import { region } from '@/lib/region';
import { cn } from '@/lib/utils';
import { menu, policies, account } from '@/routes';
import { quote as quoteRoute, store as storeRoute } from '@/routes/checkout';

type SavedAddress = {
    id: number;
    label: string | null;
    line: string;
    instructions: string | null;
};

type Props = {
    /** For dropping a pin on a new address; null until the restaurant's pin is set. */
    map: MapPin | null;
    contact: { name: string; email: string; phone: string | null };
    addresses: SavedAddress[];
    club: ClubCard | null;
    rewards: { key: string; name: string; points: number; value: number }[];
    ordering: Ordering;
    checkout: {
        tipPercentages: number[];
        defaultTip: number;
        cashChangeUpTo: number;
        cardEnabled: boolean;
        largeOrderSubtotal: number;
        largeOrderItems: number;
        largeOrderLeadHours: number;
    };
    restaurant: { address: string; phone: string };
};

type Quote = {
    items: {
        index: number;
        unitPrice: number;
        quantity: number;
        lineTotal: number;
    }[];
    errors: Record<string, string>;
    count: number;
    subtotal: number;
    promo: { code: string; summary: string } | null;
    promoError: string | null;
    discount: number;
    /** The discount, or the delivery fee a free delivery code waived. */
    promoSaving: number;
    reward: { key: string; name: string } | null;
    rewardError: string | null;
    rewardValue: number;
    pointsEarned: number;
    deliveryFee: number;
    /** False while the fee is a "from" price: no complete address yet. */
    deliveryFeeKnown: boolean;
    /** "2.4 mi" from the restaurant, when the address was found on the map. */
    deliveryDistance: string | null;
    /** Why we can't deliver there. */
    deliveryProblem: string | null;
    freeDelivery: boolean;
    serviceFee: number;
    tax: number;
    /** UK VAT: already in the prices, shown under the total. */
    taxIncluded: boolean;
    taxName: string;
    tipPercent: number;
    tip: number;
    total: number;
    largeOrder: boolean;
    minimumProblem: string | null;
    timeProblem: string | null;
};

type PaymentChoice = 'card' | 'cash';

const SLOT_GROUPS = [
    { label: 'Lunch', hint: '12 – 3 pm', from: 0, to: 15 * 60 },
    { label: 'Afternoon', hint: '3 – 5 pm', from: 15 * 60, to: 17 * 60 },
    { label: 'Dinner', hint: '5 – 9 pm', from: 17 * 60, to: 21 * 60 },
    { label: 'Late night', hint: 'after 9 pm', from: 21 * 60, to: 24 * 60 },
];

function isoDate(today: string, offset: number): string {
    const d = dateFor(today, offset);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export default function CheckoutPage({
    map,
    contact,
    addresses,
    club,
    rewards,
    ordering,
    checkout,
    restaurant,
}: Props) {
    const cart = useCart();
    const getInitials = useInitials();
    const delivery = cart.mode === 'delivery';
    // Before opening and after the last order, only scheduled times are offered.
    const closedNote = asapBlocked(ordering);

    const [addressId, setAddressId] = useState<number | 'new'>(
        addresses[0]?.id ?? 'new',
    );
    const [address, setAddress] = useState<{
        line1: string;
        line2: string;
        city: string;
        postcode: string;
        /** Where the customer dropped the pin, if they used the map. */
        latitude: number | null;
        longitude: number | null;
    }>({
        line1: '',
        line2: '',
        city: '',
        postcode: '',
        latitude: null,
        longitude: null,
    });
    const [saveAddress, setSaveAddress] = useState(true);
    const [riderNote, setRiderNote] = useState(
        addresses[0]?.instructions ?? '',
    );
    const [phone, setPhone] = useState(contact.phone ?? '');
    const [scheduling, setScheduling] = useState(
        cart.orderTime !== null || closedNote !== null,
    );
    const [dayTab, setDayTab] = useState(cart.orderTime?.dayOffset ?? 0);
    // Cash on delivery (or at pickup) is chosen until the customer picks card.
    const [payment, setPayment] = useState<PaymentChoice>('cash');
    const [tip, setTip] = useState(checkout.defaultTip);
    const [promoInput, setPromoInput] = useState('');
    const [appliedPromo, setAppliedPromo] = useState<string | null>(null);
    const [promoError, setPromoError] = useState<string | null>(null);
    const [reward, setReward] = useState<string | null>(null);
    const [celebration, setCelebration] = useState(0);
    const justApplied = useRef(false);
    const [quote, setQuote] = useState<Quote | null>(null);
    // A new address is sent for pricing when a field is left, not on every key.
    const [pricedAddress, setPricedAddress] = useState(address);
    const [quoteFailed, setQuoteFailed] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const linesPayload = useMemo(
        () =>
            cart.lines.map((l) => ({
                dishId: l.dishId,
                choiceIds: l.choiceIds,
                qty: l.qty,
                note: l.note || null,
            })),
        [cart.lines],
    );
    const when = scheduling ? cart.orderTime : null;
    const timePayload = when
        ? {
              scheduled_date: isoDate(ordering.today, when.dayOffset),
              scheduled_minutes: when.minutes,
          }
        : {};

    // Live, server-priced summary.
    useEffect(() => {
        if (linesPayload.length === 0) {
            setQuote(null);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            postJson<Quote>(
                quoteRoute.url(),
                {
                    lines: linesPayload,
                    fulfilment: cart.mode,
                    ...timePayload,
                    promo_code: appliedPromo,
                    reward,
                    tip_percent: delivery ? tip : 0,
                    ...(delivery
                        ? addressId === 'new'
                            ? { address: pricedAddress }
                            : { address_id: addressId }
                        : {}),
                },
                controller.signal,
            )
                .then((q) => {
                    setQuote(q);
                    setQuoteFailed(false);

                    if (appliedPromo && q.promoError) {
                        setPromoError(q.promoError);
                        setAppliedPromo(null);
                    } else if (appliedPromo && q.promo && justApplied.current) {
                        justApplied.current = false;
                        setCelebration((n) => n + 1);
                    }
                })
                .catch((e) => {
                    if (
                        !(e instanceof DOMException && e.name === 'AbortError')
                    ) {
                        setQuoteFailed(e instanceof HttpError);
                    }
                });
        }, 200);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
        // timePayload is derived from `when`.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [
        linesPayload,
        cart.mode,
        when?.dayOffset,
        when?.minutes,
        appliedPromo,
        reward,
        tip,
        delivery,
        addressId,
        pricedAddress,
    ]);

    const largeOrder = quote?.largeOrder ?? false;

    useEffect(() => {
        if (largeOrder) {
            setScheduling(true);
        }
    }, [largeOrder]);

    // Time windows the customer can pick (big orders need a day's notice).
    const leadMinutes = largeOrder ? checkout.largeOrderLeadHours * 60 : 0;
    const slotsOn = (day: number) =>
        slotsFor(ordering, day, cart.mode).filter(
            (m) => day * 1440 + m >= ordering.nowMinutes + leadMinutes,
        );
    const days = Array.from(
        { length: ordering.scheduleDays + 1 },
        (_, i) => i,
    ).filter((d) => slotsOn(d).length > 0);
    const shownDay = days.includes(dayTab) ? dayTab : (days[0] ?? 0);
    // A time picked earlier that no longer fits (too soon now, or a big order) doesn't count.
    const validTime: OrderTime =
        cart.orderTime &&
        slotsOn(cart.orderTime.dayOffset).includes(cart.orderTime.minutes)
            ? cart.orderTime
            : null;

    const applyPromo = () => {
        const code = promoInput.trim().toUpperCase();

        if (!code) {
            return;
        }

        setPromoError(null);
        justApplied.current = true;
        setAppliedPromo(code);
    };

    const placeOrder = () => {
        if (scheduling && !validTime) {
            setErrors({ scheduled_minutes: 'Pick a time window to continue.' });

            return;
        }

        setProcessing(true);
        router.post(
            storeRoute.url(),
            {
                lines: linesPayload,
                fulfilment: cart.mode,
                ...timePayload,
                promo_code: appliedPromo,
                reward,
                tip_percent: delivery ? tip : 0,
                phone,
                address_id: delivery && addressId !== 'new' ? addressId : null,
                address: delivery && addressId === 'new' ? address : null,
                save_address: saveAddress,
                rider_note: delivery ? riderNote || null : null,
                payment_method: payment,
            },
            {
                preserveScroll: true,
                onError: (errs) => setErrors(errs as Record<string, string>),
                onSuccess: () => cart.clear(),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const lineError = (i: number) =>
        errors[`lines.${i}`] ?? quote?.errors[`lines.${i}`];
    const blockingCount = cart.lines.filter((_, i) => lineError(i)).length;
    const errorList = Object.entries(errors).filter(
        ([key]) =>
            !key.startsWith('lines.') &&
            !['delivery_area', 'minimum'].includes(key),
    );

    if (!cart.ready) {
        return (
            <>
                <Head title="Checkout" />
                <main id="main" aria-busy="true" className="min-h-[60vh]" />
            </>
        );
    }

    if (cart.lines.length === 0) {
        return (
            <>
                <Head title="Checkout" />
                <main
                    id="main"
                    className="mx-auto flex max-w-[640px] flex-col items-center gap-4 px-5 py-24 text-center"
                >
                    <AppLogoIcon className="size-14 text-ember-link" />
                    <h1 className="font-display text-4xl font-semibold">
                        Your order is empty
                    </h1>
                    <p className="text-ember-text">
                        Add a few dishes from the menu, then come back here to
                        check out.
                    </p>
                    <Link
                        href={menu()}
                        className="mt-2 rounded-full bg-ember-flame px-7 py-4 font-bold text-ember-charcoal"
                    >
                        Browse the menu
                    </Link>
                </main>
            </>
        );
    }

    return (
        <>
            <Head title="Checkout" />
            <main
                id="main"
                className="mx-auto flex max-w-[1240px] flex-col gap-8 px-5 pt-10 pb-28 md:px-8 md:pt-12"
            >
                <div className="flex flex-col gap-2">
                    <nav
                        aria-label="Breadcrumb"
                        className="text-sm text-ember-caption"
                    >
                        <Link href={menu()} className="text-ember-caption">
                            Menu
                        </Link>{' '}
                        <span aria-hidden="true">/</span>{' '}
                        <span className="font-bold text-ember-charcoal">
                            Checkout
                        </span>
                    </nav>
                    <h1 className="font-display text-[40px] leading-[1.05] font-semibold md:text-[52px]">
                        Checkout
                    </h1>
                    {ordering.paused && (
                        <p
                            role="status"
                            className="rounded-2xl bg-[#FBE3D6] px-4 py-3 text-sm font-bold text-[#7A1F15]"
                        >
                            Online ordering is paused right now. Your bag is
                            saved, so please check back in a little while.
                        </p>
                    )}
                </div>

                <div className="flex flex-col gap-8 lg:flex-row lg:items-start">
                    <div className="flex min-w-0 flex-1 flex-col gap-5">
                        <Section step={1} title="How do you want your food?">
                            <div
                                role="radiogroup"
                                aria-label="Order type"
                                className="grid gap-3 sm:grid-cols-2"
                            >
                                <RadioTile
                                    checked={delivery}
                                    onSelect={() => cart.setMode('delivery')}
                                    title="Delivery"
                                >
                                    {ordering.deliveryEta} ·{' '}
                                    {quote?.freeDelivery
                                        ? 'Free delivery'
                                        : `${ordering.deliveryFeeFrom ? 'From ' : ''}${money(ordering.deliveryFee)}, free over ${money(ordering.freeDeliveryOver)}`}
                                </RadioTile>
                                <RadioTile
                                    checked={!delivery}
                                    onSelect={() => cart.setMode('pickup')}
                                    title="Pickup"
                                >
                                    Ready in {ordering.pickupEta} · Always free
                                </RadioTile>
                            </div>
                        </Section>

                        <Section step={2} title="Contact details">
                            <div className="flex items-center gap-3.5 rounded-[18px] bg-ember-cream p-4">
                                <span
                                    aria-hidden="true"
                                    className="flex size-12 shrink-0 items-center justify-center rounded-full bg-ember-gold font-bold"
                                >
                                    {getInitials(contact.name)}
                                </span>
                                <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span className="text-base font-bold">
                                        {contact.name}
                                    </span>
                                    <span className="text-sm [overflow-wrap:anywhere] text-ember-text">
                                        {contact.email}
                                    </span>
                                </span>
                                <Link
                                    href={account.url({
                                        query: { tab: 'profile' },
                                    })}
                                    className="shrink-0 text-sm font-bold text-ember-link"
                                >
                                    Edit
                                </Link>
                            </div>
                            <Field label="Phone number" error={errors.phone}>
                                <input
                                    type="tel"
                                    autoComplete="tel"
                                    value={phone}
                                    onChange={(e) => setPhone(e.target.value)}
                                    placeholder={region().phoneExample}
                                    aria-invalid={!!errors.phone}
                                    className={inputClass(!!errors.phone)}
                                />
                            </Field>
                        </Section>

                        <Section
                            step={3}
                            title={
                                delivery
                                    ? 'Delivery address'
                                    : 'Pickup location'
                            }
                        >
                            {delivery ? (
                                <>
                                    <div
                                        role="radiogroup"
                                        aria-label="Saved addresses"
                                        className="flex flex-col gap-2.5"
                                    >
                                        {addresses.map((a) => (
                                            <RadioTile
                                                key={a.id}
                                                checked={addressId === a.id}
                                                onSelect={() => {
                                                    setAddressId(a.id);
                                                    setRiderNote(
                                                        a.instructions ?? '',
                                                    );
                                                }}
                                                title={a.label ?? a.line}
                                            >
                                                {a.label
                                                    ? a.line
                                                    : 'Saved address'}
                                            </RadioTile>
                                        ))}
                                        {addresses.length > 0 && (
                                            <RadioTile
                                                checked={addressId === 'new'}
                                                onSelect={() =>
                                                    setAddressId('new')
                                                }
                                                title="Use a new address"
                                            >
                                                Deliver somewhere else
                                            </RadioTile>
                                        )}
                                    </div>
                                    {addressId === 'new' && (
                                        <div
                                            className="grid items-end gap-4 sm:grid-cols-6"
                                            onBlur={() =>
                                                setPricedAddress(address)
                                            }
                                        >
                                            {map && (
                                                <LocationPicker
                                                    map={map}
                                                    error={
                                                        errors[
                                                            'address.latitude'
                                                        ]
                                                    }
                                                    value={
                                                        address.latitude !==
                                                            null &&
                                                        address.longitude !==
                                                            null
                                                            ? {
                                                                  lat: address.latitude,
                                                                  lng: address.longitude,
                                                              }
                                                            : null
                                                    }
                                                    onPick={(spot, found) => {
                                                        const next = {
                                                            ...address,
                                                            latitude: spot.lat,
                                                            longitude: spot.lng,
                                                            line1:
                                                                found?.line1 ??
                                                                address.line1,
                                                            city:
                                                                found?.city ??
                                                                address.city,
                                                            postcode:
                                                                found?.postcode ??
                                                                address.postcode,
                                                        };
                                                        setAddress(next);
                                                        // The fee follows the pin straight away.
                                                        setPricedAddress(next);
                                                    }}
                                                    onClear={() => {
                                                        const next = {
                                                            ...address,
                                                            latitude: null,
                                                            longitude: null,
                                                        };
                                                        setAddress(next);
                                                        setPricedAddress(next);
                                                    }}
                                                />
                                            )}
                                            <Field
                                                label="Street address"
                                                error={errors['address.line1']}
                                                className="sm:col-span-4"
                                            >
                                                <AddressSuggest
                                                    enabled={!!map?.suggest}
                                                    autoComplete={
                                                        map?.suggest
                                                            ? 'off'
                                                            : 'address-line1'
                                                    }
                                                    value={address.line1}
                                                    onChange={(line1) =>
                                                        setAddress({
                                                            ...address,
                                                            line1,
                                                        })
                                                    }
                                                    onPick={(s) => {
                                                        const next = {
                                                            ...address,
                                                            line1:
                                                                s.line1 ??
                                                                address.line1,
                                                            city:
                                                                s.city ??
                                                                address.city,
                                                            postcode:
                                                                s.postcode ??
                                                                address.postcode,
                                                            latitude: s.lat,
                                                            longitude: s.lng,
                                                        };
                                                        setAddress(next);
                                                        setPricedAddress(next);
                                                    }}
                                                    placeholder={
                                                        map?.suggest
                                                            ? 'Start typing your address'
                                                            : region().streetExample
                                                    }
                                                    invalid={
                                                        !!errors[
                                                            'address.line1'
                                                        ]
                                                    }
                                                    className={inputClass(
                                                        !!errors[
                                                            'address.line1'
                                                        ],
                                                    )}
                                                />
                                            </Field>
                                            <Field
                                                label="Flat or floor (optional)"
                                                className="sm:col-span-2"
                                            >
                                                <input
                                                    autoComplete="address-line2"
                                                    value={address.line2}
                                                    onChange={(e) =>
                                                        setAddress({
                                                            ...address,
                                                            line2: e.target
                                                                .value,
                                                        })
                                                    }
                                                    placeholder="Flat 4B, near the park"
                                                    className={inputClass(
                                                        false,
                                                    )}
                                                />
                                            </Field>
                                            <Field
                                                label={region().city}
                                                error={errors['address.city']}
                                                className="sm:col-span-4"
                                            >
                                                <input
                                                    autoComplete="address-level2"
                                                    value={address.city}
                                                    onChange={(e) =>
                                                        setAddress({
                                                            ...address,
                                                            city: e.target
                                                                .value,
                                                        })
                                                    }
                                                    aria-invalid={
                                                        !!errors['address.city']
                                                    }
                                                    className={inputClass(
                                                        !!errors[
                                                            'address.city'
                                                        ],
                                                    )}
                                                />
                                            </Field>
                                            <Field
                                                label={region().postcode}
                                                error={
                                                    errors['address.postcode']
                                                }
                                                className="sm:col-span-2"
                                            >
                                                <input
                                                    autoComplete="postal-code"
                                                    inputMode="numeric"
                                                    value={address.postcode}
                                                    onChange={(e) =>
                                                        setAddress({
                                                            ...address,
                                                            postcode:
                                                                e.target.value,
                                                        })
                                                    }
                                                    placeholder={region().postcodeExample}
                                                    aria-invalid={
                                                        !!errors[
                                                            'address.postcode'
                                                        ]
                                                    }
                                                    className={inputClass(
                                                        !!errors[
                                                            'address.postcode'
                                                        ],
                                                    )}
                                                />
                                            </Field>
                                            <label className="flex cursor-pointer items-center gap-2.5 text-sm sm:col-span-6">
                                                <input
                                                    type="checkbox"
                                                    checked={saveAddress}
                                                    onChange={(e) =>
                                                        setSaveAddress(
                                                            e.target.checked,
                                                        )
                                                    }
                                                    className="size-5 accent-ember-flame"
                                                />
                                                Save this address for next time
                                            </label>
                                        </div>
                                    )}
                                    {quote?.deliveryDistance &&
                                        !quote.deliveryProblem && (
                                            <p className="text-sm text-ember-text">
                                                About{' '}
                                                <strong>
                                                    {quote.deliveryDistance}
                                                </strong>{' '}
                                                from Ember House · delivery{' '}
                                                {quote.freeDelivery
                                                    ? 'free'
                                                    : money(quote.deliveryFee)}
                                            </p>
                                        )}
                                    <Field label="Instructions for the rider (optional)">
                                        <textarea
                                            value={riderNote}
                                            onChange={(e) =>
                                                setRiderNote(
                                                    e.target.value.slice(
                                                        0,
                                                        255,
                                                    ),
                                                )
                                            }
                                            rows={2}
                                            placeholder="Gate code 1234, leave at the door"
                                            className="resize-none rounded-[14px] border-[1.5px] border-[#D9CCB9] bg-white px-4 py-3.5 text-base"
                                        />
                                    </Field>
                                </>
                            ) : (
                                <div className="flex items-center gap-[18px] rounded-[18px] bg-ember-cream p-4">
                                    <span
                                        aria-hidden="true"
                                        className="flex size-16 shrink-0 items-center justify-center rounded-2xl bg-ember-charcoal"
                                    >
                                        <AppLogoIcon className="size-8 text-ember-flame" />
                                    </span>
                                    <div className="flex flex-col gap-1">
                                        <span className="text-[17px] font-bold">
                                            Ember House
                                        </span>
                                        <span className="text-sm text-ember-text">
                                            {restaurant.address}
                                        </span>
                                        <span className="text-[13px] text-ember-text">
                                            Call us on {restaurant.phone}
                                        </span>
                                    </div>
                                </div>
                            )}
                        </Section>

                        <Section step={4} title="When?">
                            <div
                                role="radiogroup"
                                aria-label="Order time"
                                className="grid gap-3 sm:grid-cols-2"
                            >
                                <RadioTile
                                    checked={!scheduling}
                                    disabled={largeOrder || closedNote !== null}
                                    onSelect={() => {
                                        setScheduling(false);
                                        cart.setOrderTime(null);
                                    }}
                                    title="As soon as possible"
                                >
                                    {closedNote
                                        ? 'Not available right now'
                                        : delivery
                                          ? `Delivery in about ${ordering.deliveryEta}`
                                          : `Ready in about ${ordering.pickupEta}`}
                                </RadioTile>
                                <RadioTile
                                    checked={scheduling}
                                    onSelect={() => setScheduling(true)}
                                    title="Schedule ahead"
                                >
                                    Up to {ordering.scheduleDays} days ahead
                                </RadioTile>
                            </div>

                            {closedNote && !largeOrder && (
                                <p
                                    role="note"
                                    className="rounded-[14px] bg-[#FBEBD0] px-3.5 py-3 text-sm leading-normal text-[#4A3A1E]"
                                >
                                    {closedNote}
                                </p>
                            )}

                            {largeOrder && (
                                <p
                                    role="note"
                                    className="rounded-[14px] bg-[#FBEBD0] px-3.5 py-3 text-sm leading-normal text-[#4A3A1E]"
                                >
                                    Big order! Orders over{' '}
                                    {money(checkout.largeOrderSubtotal)} or{' '}
                                    {checkout.largeOrderItems} items need{' '}
                                    {checkout.largeOrderLeadHours} hours’ notice
                                    so the kitchen can prepare. Please pick a
                                    time below.
                                </p>
                            )}

                            {scheduling && (
                                <div className="flex flex-col gap-3.5">
                                    <span className="text-[13px] text-ember-caption">
                                        {ordering.slots[cart.mode]}-minute
                                        windows
                                    </span>
                                    <div
                                        role="group"
                                        aria-label="Day"
                                        className="flex gap-2 overflow-x-auto pb-1"
                                    >
                                        {days.map((d) => {
                                            const on = d === shownDay;
                                            const date = dateFor(
                                                ordering.today,
                                                d,
                                            );

                                            return (
                                                <button
                                                    key={d}
                                                    type="button"
                                                    aria-pressed={on}
                                                    onClick={() => setDayTab(d)}
                                                    className={cn(
                                                        'flex min-h-14 min-w-[74px] shrink-0 cursor-pointer flex-col items-center justify-center rounded-2xl border-[1.5px] px-3 font-bold',
                                                        on
                                                            ? 'border-ember-charcoal bg-ember-charcoal text-ember-cream'
                                                            : 'border-[#DCCFBD] bg-white',
                                                    )}
                                                >
                                                    <span className="text-xs">
                                                        {d <= 1
                                                            ? dayLabel(
                                                                  ordering.today,
                                                                  d,
                                                              )
                                                            : date.toLocaleDateString(
                                                                  'en-US',
                                                                  {
                                                                      weekday:
                                                                          'short',
                                                                  },
                                                              )}
                                                    </span>
                                                    <span className="text-sm">
                                                        {date.toLocaleDateString(
                                                            'en-US',
                                                            {
                                                                month: 'short',
                                                                day: 'numeric',
                                                            },
                                                        )}
                                                    </span>
                                                </button>
                                            );
                                        })}
                                    </div>
                                    {SLOT_GROUPS.map((group) => {
                                        const slots = slotsOn(shownDay).filter(
                                            (m) =>
                                                m >= group.from && m < group.to,
                                        );

                                        return (
                                            <div
                                                key={group.label}
                                                className="flex flex-col gap-2"
                                            >
                                                <span className="text-sm font-bold text-ember-text">
                                                    {group.label}{' '}
                                                    <span className="font-medium text-ember-caption">
                                                        · {group.hint}
                                                    </span>
                                                </span>
                                                {slots.length === 0 ? (
                                                    <span className="text-[13px] text-ember-caption">
                                                        No{' '}
                                                        {group.label.toLowerCase()}{' '}
                                                        windows left on this
                                                        day.
                                                    </span>
                                                ) : (
                                                    <div
                                                        role="group"
                                                        aria-label={`${group.label} time windows`}
                                                        className="grid grid-cols-3 gap-2 sm:grid-cols-6"
                                                    >
                                                        {slots.map((m) => {
                                                            const on =
                                                                validTime?.dayOffset ===
                                                                    shownDay &&
                                                                validTime.minutes ===
                                                                    m;

                                                            return (
                                                                <button
                                                                    key={m}
                                                                    type="button"
                                                                    aria-pressed={
                                                                        on
                                                                    }
                                                                    aria-label={`${dayLabel(ordering.today, shownDay)}, ${formatMinutes(m)} to ${formatMinutes(m + ordering.slots[cart.mode])}`}
                                                                    onClick={() =>
                                                                        cart.setOrderTime(
                                                                            {
                                                                                dayOffset:
                                                                                    shownDay,
                                                                                minutes:
                                                                                    m,
                                                                            },
                                                                        )
                                                                    }
                                                                    className={cn(
                                                                        'min-h-11 cursor-pointer rounded-xl border-[1.5px] text-sm font-bold',
                                                                        on
                                                                            ? 'border-ember-flame bg-[#FFF4EC]'
                                                                            : 'border-[#E4D8C6] bg-white hover:border-ember-charcoal',
                                                                    )}
                                                                >
                                                                    {formatMinutes(
                                                                        m,
                                                                    )}
                                                                </button>
                                                            );
                                                        })}
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                    {validTime && (
                                        <div className="flex items-start gap-2.5 rounded-[14px] bg-[#E3F0D8] px-3.5 py-3 text-sm text-ember-success">
                                            <Check
                                                className="mt-0.5 size-[18px] shrink-0"
                                                strokeWidth={2.4}
                                                aria-hidden="true"
                                            />
                                            <span>
                                                <strong>
                                                    {dayLabel(
                                                        ordering.today,
                                                        validTime.dayOffset,
                                                    )}
                                                    ,{' '}
                                                    {formatMinutes(
                                                        validTime.minutes,
                                                    )}{' '}
                                                    –{' '}
                                                    {formatMinutes(
                                                        validTime.minutes +
                                                            ordering.slots[
                                                                cart.mode
                                                            ],
                                                    )}
                                                </strong>
                                                <br />
                                                We’ll start cooking shortly
                                                before your window.
                                            </span>
                                        </div>
                                    )}
                                </div>
                            )}
                            {(errors.scheduled_minutes ||
                                (quote?.timeProblem &&
                                    (!scheduling || validTime))) && (
                                <span
                                    role="alert"
                                    className="text-[13px] font-bold text-ember-danger"
                                >
                                    {errors.scheduled_minutes ??
                                        quote?.timeProblem}
                                </span>
                            )}
                        </Section>

                        <Section step={5} title="Payment">
                            <div
                                role="radiogroup"
                                aria-label="Payment method"
                                className="flex flex-col gap-2.5"
                            >
                                {checkout.cardEnabled && (
                                    <RadioTile
                                        checked={payment === 'card'}
                                        onSelect={() => setPayment('card')}
                                        title="Card, Apple Pay or Google Pay"
                                    >
                                        You’ll pay securely on the next step.
                                        Card details go straight to Stripe.
                                    </RadioTile>
                                )}
                                <RadioTile
                                    checked={payment === 'cash'}
                                    onSelect={() => setPayment('cash')}
                                    title={
                                        delivery
                                            ? 'Cash on delivery'
                                            : 'Pay at pickup'
                                    }
                                >
                                    {delivery
                                        ? `Pay the rider when your food arrives. They carry change for up to ${money(checkout.cashChangeUpTo)}.`
                                        : 'Pay at the counter when you collect.'}
                                </RadioTile>
                            </div>
                            {errors.payment_method && (
                                <span
                                    role="alert"
                                    className="text-[13px] font-bold text-ember-danger"
                                >
                                    {errors.payment_method}
                                </span>
                            )}
                        </Section>

                        {delivery && (
                            <section
                                aria-labelledby="tip"
                                className="flex flex-col gap-3.5 rounded-3xl border border-ember-line bg-white p-6 md:p-7"
                            >
                                <h2
                                    id="tip"
                                    className="font-display text-[22px] font-semibold"
                                >
                                    Tip your rider
                                </h2>
                                <p className="text-sm text-ember-text">
                                    100% of your tip goes to the rider.
                                </p>
                                <div
                                    role="group"
                                    aria-label="Tip amount"
                                    className="grid grid-cols-4 gap-2.5"
                                >
                                    {checkout.tipPercentages.map((p) => (
                                        <button
                                            key={p}
                                            type="button"
                                            aria-pressed={tip === p}
                                            onClick={() => setTip(p)}
                                            className={cn(
                                                'flex min-h-14 cursor-pointer flex-col items-center justify-center rounded-2xl border-[1.5px]',
                                                tip === p
                                                    ? 'border-ember-charcoal bg-ember-charcoal text-ember-cream'
                                                    : 'border-[#DCCFBD] bg-white',
                                            )}
                                        >
                                            <span className="text-base font-bold">
                                                {p === 0 ? 'No tip' : `${p}%`}
                                            </span>
                                            {p > 0 && quote && (
                                                <span className="text-xs opacity-85">
                                                    {money(
                                                        (quote.subtotal * p) /
                                                            100,
                                                    )}
                                                </span>
                                            )}
                                        </button>
                                    ))}
                                </div>
                            </section>
                        )}
                    </div>

                    {/* Summary */}
                    <aside
                        aria-label="Order summary"
                        className="w-full lg:sticky lg:top-6 lg:w-[400px] lg:shrink-0"
                    >
                        <div className="flex flex-col gap-[18px] rounded-[28px] border border-ember-line bg-white p-6 md:p-7">
                            <div className="flex items-center justify-between">
                                <h2 className="font-display text-[26px] font-semibold">
                                    Your order
                                </h2>
                                <Link
                                    href={menu()}
                                    className="text-sm font-bold text-ember-link"
                                >
                                    Add items
                                </Link>
                            </div>

                            <ul className="flex flex-col gap-3.5">
                                {cart.lines.map((line, i) => {
                                    const priced = quote?.items.find(
                                        (it) => it.index === i,
                                    );
                                    const problem = lineError(i);

                                    return (
                                        <li
                                            key={line.key}
                                            className="flex gap-3 border-b border-[#F0E6D8] pb-3.5"
                                        >
                                            {line.image ? (
                                                <img
                                                    src={line.image}
                                                    alt=""
                                                    className="size-[60px] shrink-0 rounded-[14px] object-cover"
                                                />
                                            ) : (
                                                <div
                                                    aria-hidden="true"
                                                    className="flex size-[60px] shrink-0 items-center justify-center rounded-[14px] bg-ember-sand"
                                                >
                                                    <AppLogoIcon className="size-6 text-ember-link" />
                                                </div>
                                            )}
                                            <div className="flex min-w-0 flex-1 flex-col gap-1">
                                                <div className="flex justify-between gap-2 text-[15px] font-bold">
                                                    <span>{line.name}</span>
                                                    <span>
                                                        {money(
                                                            priced?.lineTotal ??
                                                                line.unit *
                                                                    line.qty,
                                                        )}
                                                    </span>
                                                </div>
                                                {line.detail && (
                                                    <span className="text-xs leading-[1.45] text-ember-caption">
                                                        {line.detail}
                                                    </span>
                                                )}
                                                {problem && (
                                                    <span
                                                        role="alert"
                                                        className="text-xs font-bold text-ember-danger"
                                                    >
                                                        {problem}
                                                    </span>
                                                )}
                                                <div className="mt-1 flex items-center justify-between">
                                                    <div className="flex items-center gap-0.5 rounded-full border border-[#DCCFBD] p-0.5">
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                cart.changeQty(
                                                                    line.key,
                                                                    -1,
                                                                )
                                                            }
                                                            aria-label={`Remove one ${line.name}`}
                                                            className="flex size-8 cursor-pointer items-center justify-center rounded-full bg-ember-cream"
                                                        >
                                                            <Minus
                                                                className="size-3"
                                                                strokeWidth={3}
                                                                aria-hidden="true"
                                                            />
                                                        </button>
                                                        <span className="min-w-[22px] text-center text-sm font-bold">
                                                            {line.qty}
                                                        </span>
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                cart.changeQty(
                                                                    line.key,
                                                                    1,
                                                                )
                                                            }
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
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            cart.changeQty(
                                                                line.key,
                                                                -line.qty,
                                                            )
                                                        }
                                                        className="min-h-8 cursor-pointer px-1 text-[13px] font-bold text-[#8F3212]"
                                                    >
                                                        Remove
                                                    </button>
                                                </div>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>

                            <div className="relative flex flex-col gap-2">
                                {celebration > 0 && quote?.promo && (
                                    <PromoCelebration
                                        key={celebration}
                                        saved={money(quote.promoSaving)}
                                    />
                                )}
                                {quote?.promo ? (
                                    <div className="flex items-center justify-between rounded-[14px] bg-[#E3F0D8] px-3.5 py-3 text-sm text-ember-success">
                                        <span>
                                            <strong>{quote.promo.code}</strong>{' '}
                                            applied · {quote.promo.summary}
                                        </span>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setAppliedPromo(null);
                                                setPromoInput('');
                                                setCelebration(0);
                                            }}
                                            className="min-h-8 cursor-pointer font-bold"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                ) : (
                                    <>
                                        <label
                                            className="flex flex-col gap-1.5 text-sm font-medium"
                                            htmlFor="promo"
                                        >
                                            Promo code
                                        </label>
                                        <form
                                            className="flex gap-2"
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                applyPromo();
                                            }}
                                        >
                                            <input
                                                id="promo"
                                                value={promoInput}
                                                onChange={(e) => {
                                                    setPromoInput(
                                                        e.target.value,
                                                    );
                                                    setPromoError(null);
                                                }}
                                                placeholder="EMBER10"
                                                aria-invalid={
                                                    !!(
                                                        promoError ||
                                                        errors.promo_code
                                                    )
                                                }
                                                className="h-12 min-w-0 flex-1 rounded-[14px] border-[1.5px] border-[#D9CCB9] bg-white px-3.5 text-[15px] uppercase placeholder:normal-case"
                                            />
                                            <button
                                                type="submit"
                                                disabled={
                                                    !promoInput.trim() ||
                                                    appliedPromo !== null
                                                }
                                                className="h-12 cursor-pointer rounded-[14px] border-[1.5px] border-ember-charcoal px-[18px] font-bold disabled:cursor-default disabled:opacity-50"
                                            >
                                                {appliedPromo
                                                    ? 'Checking…'
                                                    : 'Apply'}
                                            </button>
                                        </form>
                                        {(promoError || errors.promo_code) && (
                                            <span
                                                role="alert"
                                                className="text-[13px] text-ember-danger"
                                            >
                                                {promoError ??
                                                    errors.promo_code}
                                            </span>
                                        )}
                                    </>
                                )}
                            </div>

                            {club && (
                                <div
                                    role="group"
                                    aria-label="Use a reward"
                                    className="flex flex-col gap-2 text-sm"
                                >
                                    <span className="font-medium">
                                        Ember rewards ·{' '}
                                        {club.points.toLocaleString('en-US')}{' '}
                                        points
                                    </span>
                                    {rewards.map((r) => (
                                        <button
                                            key={r.key}
                                            type="button"
                                            aria-pressed={reward === r.key}
                                            onClick={() =>
                                                setReward(
                                                    reward === r.key
                                                        ? null
                                                        : r.key,
                                                )
                                            }
                                            className={cn(
                                                'flex min-h-12 cursor-pointer items-center justify-between gap-3 rounded-[14px] border-[1.5px] px-3.5 py-2 text-left',
                                                reward === r.key
                                                    ? 'border-ember-success bg-[#E3F0D8] text-ember-success'
                                                    : 'border-[#D9CCB9] bg-white',
                                            )}
                                        >
                                            <span className="flex flex-col">
                                                <strong>{r.name}</strong>
                                                <span>
                                                    Up to {money(r.value)} off
                                                    {r.points > 0 &&
                                                        ` · ${r.points.toLocaleString('en-US')} points`}
                                                </span>
                                            </span>
                                            <span className="font-bold">
                                                {reward === r.key
                                                    ? 'Remove'
                                                    : 'Use'}
                                            </span>
                                        </button>
                                    ))}
                                    {rewards.length === 0 && club.next && (
                                        <span className="text-ember-text">
                                            {club.next.toGo.toLocaleString(
                                                'en-US',
                                            )}{' '}
                                            more points for “{club.next.name}”.
                                        </span>
                                    )}
                                    {(errors.reward ?? quote?.rewardError) && (
                                        <span
                                            role="alert"
                                            className="text-[13px] text-ember-danger"
                                        >
                                            {errors.reward ??
                                                quote?.rewardError}
                                        </span>
                                    )}
                                    {quote && quote.pointsEarned > 0 && (
                                        <span className="text-ember-text">
                                            You’ll earn {quote.pointsEarned}{' '}
                                            {quote.pointsEarned === 1
                                                ? 'point'
                                                : 'points'}{' '}
                                            with this order.
                                        </span>
                                    )}
                                </div>
                            )}

                            <dl className="flex flex-col gap-2 border-t border-dashed border-[#DCCFBD] pt-4 text-[15px] text-ember-text">
                                <SummaryRow
                                    label={`Subtotal · ${cart.count} ${cart.count === 1 ? 'item' : 'items'}`}
                                    value={quote ? money(quote.subtotal) : '…'}
                                />
                                {quote && quote.discount > 0 && (
                                    <SummaryRow
                                        label="Promo discount"
                                        value={`−${money(quote.discount)}`}
                                        className="text-ember-success"
                                    />
                                )}
                                {quote && quote.rewardValue > 0 && (
                                    <SummaryRow
                                        label={quote.reward?.name ?? 'Reward'}
                                        value={`−${money(quote.rewardValue)}`}
                                        className="text-ember-success"
                                    />
                                )}
                                {delivery && (
                                    <SummaryRow
                                        label="Delivery"
                                        value={
                                            quote
                                                ? quote.deliveryFee > 0
                                                    ? `${quote.deliveryFeeKnown ? '' : 'from '}${money(quote.deliveryFee)}`
                                                    : 'Free'
                                                : '…'
                                        }
                                    />
                                )}
                                <SummaryRow
                                    label="Service fee"
                                    value={
                                        quote ? money(quote.serviceFee) : '…'
                                    }
                                />
                                {!quote?.taxIncluded && (
                                    <SummaryRow
                                        label={quote?.taxName ?? 'Tax'}
                                        value={quote ? money(quote.tax) : '…'}
                                    />
                                )}
                                {delivery && (
                                    <SummaryRow
                                        label={`Rider tip (${quote?.tipPercent ?? tip}%)`}
                                        value={quote ? money(quote.tip) : '…'}
                                    />
                                )}
                                <div className="mt-2 flex items-baseline justify-between text-ember-charcoal">
                                    <dt className="text-lg font-bold">Total</dt>
                                    <dd className="font-display text-[30px] font-semibold">
                                        {quote ? money(quote.total) : '…'}
                                    </dd>
                                </div>
                                {quote?.taxIncluded && quote.tax > 0 && (
                                    <p className="-mt-1 text-right text-[13px] text-ember-caption">
                                        Includes {money(quote.tax)}{' '}
                                        {quote.taxName}
                                    </p>
                                )}
                            </dl>

                            {quoteFailed && (
                                <p
                                    role="alert"
                                    className="rounded-[14px] bg-[#FBE3D6] px-3.5 py-3 text-sm font-bold text-[#7A1F15]"
                                >
                                    We couldn’t update your total. Check your
                                    connection and try again.
                                </p>
                            )}
                            {(quote?.deliveryProblem ??
                                quote?.minimumProblem ??
                                errors.delivery_area) && (
                                <p
                                    role="alert"
                                    className="rounded-[14px] bg-[#FBEBD0] px-3.5 py-3 text-sm font-bold text-[#4A3A1E]"
                                >
                                    {quote?.deliveryProblem ??
                                        quote?.minimumProblem ??
                                        errors.delivery_area}
                                </p>
                            )}
                            {(errorList.length > 0 || blockingCount > 0) && (
                                <div
                                    role="alert"
                                    className="rounded-[14px] bg-[#FBE3D6] px-3.5 py-3 text-sm font-bold text-[#7A1F15]"
                                >
                                    {blockingCount > 0
                                        ? `${blockingCount} ${blockingCount === 1 ? 'item needs' : 'items need'} your attention before you can order.`
                                        : 'Please fix the highlighted details above.'}
                                </div>
                            )}
                            <button
                                type="button"
                                onClick={placeOrder}
                                disabled={
                                    processing ||
                                    !quote ||
                                    blockingCount > 0 ||
                                    quote.minimumProblem !== null ||
                                    (delivery &&
                                        quote.deliveryProblem !== null) ||
                                    ordering.paused
                                }
                                className="h-[60px] cursor-pointer rounded-full bg-ember-flame text-[17px] font-bold text-ember-charcoal disabled:cursor-not-allowed disabled:opacity-60"
                            >
                                {processing
                                    ? 'Placing your order…'
                                    : payment === 'card'
                                      ? `Continue to payment · ${quote ? money(quote.total) : ''}`
                                      : `Place order · ${quote ? money(quote.total) : ''}`}
                            </button>
                            <span className="text-center text-xs text-ember-caption">
                                By placing your order you agree to our{' '}
                                <a
                                    href={policies('terms').url}
                                    target="_blank"
                                    className="underline"
                                >
                                    terms
                                </a>{' '}
                                and{' '}
                                <a
                                    href={policies('refunds').url}
                                    target="_blank"
                                    className="underline"
                                >
                                    refund policy
                                </a>
                                .
                            </span>
                        </div>
                    </aside>
                </div>
            </main>
        </>
    );
}

function Section({
    step,
    title,
    children,
}: {
    step: number;
    title: string;
    children: ReactNode;
}) {
    const id = `step-${step}`;

    return (
        <section
            aria-labelledby={id}
            className="flex flex-col gap-[18px] rounded-3xl border border-ember-line bg-white p-6 md:p-7"
        >
            <h2
                id={id}
                className="flex items-center gap-3 font-display text-2xl font-semibold"
            >
                <span className="flex size-8 items-center justify-center rounded-full bg-ember-charcoal font-sans text-[15px] text-ember-gold">
                    {step}
                </span>
                {title}
            </h2>
            {children}
        </section>
    );
}

function RadioTile({
    checked,
    onSelect,
    title,
    children,
    disabled = false,
}: {
    checked: boolean;
    onSelect: () => void;
    title: string;
    children: ReactNode;
    disabled?: boolean;
}) {
    return (
        <button
            type="button"
            role="radio"
            aria-checked={checked}
            disabled={disabled}
            onClick={onSelect}
            className={cn(
                'flex cursor-pointer items-start gap-3.5 rounded-[18px] border-[1.5px] p-4 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-50',
                checked
                    ? 'border-ember-flame bg-[#FFF4EC]'
                    : 'border-[#E4D8C6] bg-white hover:border-ember-charcoal',
            )}
        >
            <span
                aria-hidden="true"
                className={cn(
                    'mt-0.5 size-5 shrink-0 rounded-full border-2',
                    checked
                        ? 'border-ember-flame bg-ember-flame shadow-[inset_0_0_0_3px_#fff]'
                        : 'border-[#CDBFAB]',
                )}
            />
            <span className="flex min-w-0 flex-col gap-1">
                <span className="text-[17px] font-bold">{title}</span>
                <span className="text-[13px] text-ember-text">{children}</span>
            </span>
        </button>
    );
}

function Field({
    label,
    error,
    className,
    children,
}: {
    label: string;
    error?: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <label
            className={cn(
                'flex flex-col gap-1.5 text-sm font-medium',
                className,
            )}
        >
            {label}
            {children}
            {error && (
                <span className="text-[13px] font-medium text-ember-danger">
                    {error}
                </span>
            )}
        </label>
    );
}

function SummaryRow({
    label,
    value,
    className,
}: {
    label: string;
    value: string;
    className?: string;
}) {
    return (
        <div className={cn('flex justify-between', className)}>
            <dt>{label}</dt>
            <dd>{value}</dd>
        </div>
    );
}

function inputClass(invalid: boolean): string {
    return cn(
        'h-12 w-full min-w-0 rounded-[14px] border-[1.5px] bg-white px-3.5 text-base',
        invalid ? 'border-ember-danger' : 'border-[#D9CCB9]',
    );
}
