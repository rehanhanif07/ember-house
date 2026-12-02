import { Head, Link, router } from '@inertiajs/react';
import { Check, Lock } from 'lucide-react';
import { useState } from 'react';
import { money } from '@/lib/menu';
import { menu } from '@/routes';
import { cancel, card, create } from '@/routes/reservations';

type Props = {
    reservation: {
        reference: string;
        status: string;
        statusLabel: string;
        firstName: string;
        partySize: number;
        date: string;
        time: string;
        seating: string;
        occasion: string | null;
        cardLabel: string | null;
        noShowFee: number;
        canCancel: boolean;
        awaitingCard: boolean;
    };
    restaurant: { address: string; phone: string };
    holdTableMinutes: number;
};

export default function ReservationShow({
    reservation: r,
    restaurant,
    holdTableMinutes,
}: Props) {
    const [confirming, setConfirming] = useState(false);
    const [busy, setBusy] = useState(false);
    const cancelled = r.status === 'cancelled';
    const guests = `${r.partySize} ${r.partySize === 1 ? 'guest' : 'guests'}`;

    const doCancel = () => {
        setBusy(true);
        router.post(
            cancel.url(r.reference),
            {},
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    };

    if (cancelled) {
        return (
            <>
                <Head title={`Booking ${r.reference}`} />
                <main
                    id="main"
                    role="status"
                    className="mx-auto flex max-w-[560px] flex-col items-center gap-4 px-5 py-24 text-center"
                >
                    <h1 className="font-display text-[44px] font-semibold">
                        Booking cancelled
                    </h1>
                    <p className="text-ember-text">
                        Booking {r.reference} has been cancelled. We hope to see
                        you another time.
                    </p>
                    <Link
                        href={create()}
                        className="rounded-full bg-ember-flame px-[26px] py-4 font-bold text-ember-charcoal"
                    >
                        Book another table
                    </Link>
                </main>
            </>
        );
    }

    return (
        <>
            <Head title={`Booking ${r.reference}`} />
            <main
                id="main"
                className="mx-auto flex max-w-[640px] flex-col items-center gap-5 px-5 pt-16 pb-28 text-center"
            >
                <div className="flex size-[88px] items-center justify-center rounded-full bg-ember-flame">
                    <Check
                        className="size-[42px] text-ember-charcoal"
                        strokeWidth={2.4}
                        aria-hidden="true"
                    />
                </div>
                <span className="text-[13px] font-bold tracking-[2px] text-ember-link uppercase">
                    Booking {r.reference}
                </span>
                {r.awaitingCard ? (
                    <>
                        <h1 className="font-display text-[40px] leading-[1.08] font-semibold">
                            Almost done, {r.firstName}
                        </h1>
                        <p className="text-ember-text">
                            Add a card to hold your table. Nothing is charged
                            today.
                        </p>
                        <Link
                            href={card(r.reference)}
                            className="rounded-full bg-ember-flame px-6 py-4 font-bold text-ember-charcoal"
                        >
                            Add a card to confirm
                        </Link>
                    </>
                ) : (
                    <>
                        <h1 className="font-display text-[40px] leading-[1.08] font-semibold md:text-[44px]">
                            See you soon, {r.firstName}!
                        </h1>
                        <p className="leading-normal text-ember-text">
                            Your table is confirmed. We’ve emailed you the
                            details.
                        </p>
                    </>
                )}

                <dl className="grid w-full grid-cols-2 gap-4 rounded-3xl border border-ember-line bg-white p-[22px] text-left">
                    <Detail label="Date" value={r.date} />
                    <Detail label="Time" value={r.time} />
                    <Detail label="Guests" value={guests} />
                    <Detail label="Seating" value={r.seating} />
                    {r.cardLabel && (
                        <div className="col-span-2 flex items-start gap-2.5 rounded-xl bg-ember-cream px-3.5 py-2.5 text-sm text-[#4A3A1E]">
                            <Lock
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span>
                                <strong className="text-ember-charcoal">
                                    Card held: {r.cardLabel}.
                                </strong>{' '}
                                Nothing charged. {money(r.noShowFee)} only if
                                nobody arrives within {holdTableMinutes}{' '}
                                minutes.
                            </span>
                        </div>
                    )}
                    {r.occasion && (
                        <div className="col-span-2 rounded-xl bg-[#FBEBD0] px-3.5 py-2.5 text-sm font-bold text-[#4A3A1E]">
                            {r.occasion}: we’ll have something special ready.
                        </div>
                    )}
                    <div className="col-span-2 border-t border-dashed border-[#DCCFBD] pt-3">
                        <Detail
                            label="Where"
                            value={`Ember House · ${restaurant.address}`}
                        />
                    </div>
                </dl>

                {confirming ? (
                    <div
                        role="alertdialog"
                        aria-label="Cancel booking"
                        className="flex w-full flex-col gap-3 rounded-[20px] border-2 border-ember-danger bg-white p-5 text-left"
                    >
                        <span className="text-[17px] font-bold text-[#7A1F15]">
                            Cancel your table for {r.date} at {r.time}?
                        </span>
                        <span className="text-sm text-ember-text">
                            We’ll release the table to other guests. You can
                            book again anytime.
                        </span>
                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                onClick={() => setConfirming(false)}
                                className="h-[46px] cursor-pointer rounded-full bg-ember-charcoal px-5 font-bold text-ember-cream"
                            >
                                Keep my booking
                            </button>
                            <button
                                type="button"
                                onClick={doCancel}
                                disabled={busy}
                                className="h-[46px] cursor-pointer rounded-full border-[1.5px] border-ember-danger bg-white px-5 font-bold text-ember-danger disabled:opacity-60"
                            >
                                {busy ? 'Cancelling…' : 'Yes, cancel it'}
                            </button>
                        </div>
                    </div>
                ) : (
                    <div className="flex w-full flex-wrap justify-center gap-2.5">
                        <Link
                            href={menu()}
                            className="flex h-[52px] items-center rounded-full bg-ember-flame px-6 font-bold text-ember-charcoal"
                        >
                            Browse the menu
                        </Link>
                        {r.canCancel && (
                            <button
                                type="button"
                                onClick={() => setConfirming(true)}
                                className="h-[52px] cursor-pointer px-[18px] font-bold text-[#8F3212]"
                            >
                                Cancel booking
                            </button>
                        )}
                    </div>
                )}
                <p className="text-sm text-ember-text">
                    Running late or need to change something? Call us on{' '}
                    <strong>{restaurant.phone}</strong>.
                </p>
            </main>
        </>
    );
}

function Detail({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex flex-col gap-0.5">
            <dt className="text-xs text-ember-caption">{label}</dt>
            <dd className="font-bold">{value}</dd>
        </div>
    );
}
