import { Head, router } from '@inertiajs/react';
import { Banknote, CircleCheck, MapPin, Navigation, Phone } from 'lucide-react';
import { useEffect, useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';
import { delivered } from '@/routes/rider';

type Delivery = {
    number: string;
    customer: string;
    phone: string;
    address: string;
    note: string | null;
    items: string[];
    /** Cash to collect, or null when it's paid. */
    collect: string | null;
    left: string | null;
    map: string;
};

type Props = {
    token: string;
    rider: {
        firstName: string;
        onShift: boolean;
        paused: boolean;
        doneToday: number;
    };
    restaurant: { phone: string; address: string };
    deliveries: Delivery[];
};

const tel = (phone: string) => `tel:${phone.replace(/[^\d+]/g, '')}`;

/** Checks for new deliveries while the page is open and when the rider comes back to it. */
function useRefresh() {
    useEffect(() => {
        const reload = () => {
            if (document.visibilityState === 'visible') {
                router.reload({ only: ['rider', 'deliveries'] });
            }
        };
        const timer = window.setInterval(reload, 20000);
        document.addEventListener('visibilitychange', reload);

        return () => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', reload);
        };
    }, []);
}

/** The rider's phone page, opened from their personal link. */
export default function Rider({ token, rider, restaurant, deliveries }: Props) {
    useRefresh();
    const state = rider.paused
        ? { label: 'Paused', tone: 'bg-[#EFE4D4] text-ember-text' }
        : rider.onShift
          ? { label: 'On shift', tone: 'bg-[#E3F0D8] text-ember-success' }
          : { label: 'Off shift', tone: 'bg-[#EFE4D4] text-ember-text' };

    return (
        <>
            <Head title="Your deliveries" />
            <div className="min-h-screen bg-ember-cream font-sans text-ember-charcoal">
                <header className="bg-ember-charcoal px-5 pt-5 pb-6 text-ember-cream">
                    <div className="mx-auto flex max-w-[560px] flex-col gap-4">
                        <span className="flex items-center gap-2">
                            <AppLogoIcon className="size-6 text-ember-flame" />
                            <span className="font-display text-lg font-semibold">
                                Ember House
                            </span>
                        </span>
                        <div className="flex flex-wrap items-end justify-between gap-3">
                            <h1 className="font-display text-[32px] leading-none font-semibold">
                                Hi, {rider.firstName}
                            </h1>
                            <span
                                className={cn(
                                    'rounded-full px-3 py-1 text-[13px] font-bold',
                                    state.tone,
                                )}
                            >
                                {state.label}
                            </span>
                        </div>
                        <span className="text-sm text-[#CFC4B4]">
                            {rider.doneToday}{' '}
                            {rider.doneToday === 1 ? 'delivery' : 'deliveries'}{' '}
                            done today
                        </span>
                    </div>
                </header>

                <main
                    id="main"
                    className="mx-auto flex max-w-[560px] flex-col gap-4 px-4 py-5"
                >
                    {deliveries.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 rounded-[22px] border-[1.5px] border-dashed border-[#DCCFBD] bg-white/60 px-5 py-10 text-center">
                            <span className="text-lg font-bold">
                                No deliveries right now
                            </span>
                            <span className="text-sm text-ember-text">
                                {rider.onShift
                                    ? 'When the team gives you one, it shows up here. This page checks every few seconds.'
                                    : 'You’re off shift. The team switches you on when you arrive.'}
                            </span>
                        </div>
                    ) : (
                        deliveries.map((d) => (
                            <DeliveryCard key={d.number} token={token} d={d} />
                        ))
                    )}

                    <p className="text-center text-sm text-ember-text">
                        Problem with a delivery? Call the restaurant:{' '}
                        <a
                            href={tel(restaurant.phone)}
                            className="font-bold text-ember-link"
                        >
                            {restaurant.phone}
                        </a>
                    </p>
                </main>
            </div>
        </>
    );
}

function DeliveryCard({ token, d }: { token: string; d: Delivery }) {
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const first = d.customer.split(' ')[0];

    const done = () => {
        setBusy(true);
        router.post(
            delivered.url({ token, order: d.number }),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setBusy(false);
                    setAsking(false);
                },
            },
        );
    };

    return (
        <article
            aria-label={`Delivery ${d.number}`}
            className="flex flex-col gap-4 rounded-[22px] border-2 border-ember-flame bg-white p-5"
        >
            <div className="flex items-baseline justify-between gap-3">
                <span className="text-xl font-bold">{d.number}</span>
                {d.left && (
                    <span className="text-[13px] text-ember-caption">
                        Left {d.left}
                    </span>
                )}
            </div>

            <div className="flex flex-col gap-1">
                <span className="text-[17px] font-bold">{d.customer}</span>
                <span className="flex items-start gap-2 text-[17px] leading-snug">
                    <MapPin
                        className="mt-0.5 size-5 shrink-0 text-ember-link"
                        aria-hidden="true"
                    />
                    {d.address}
                </span>
                {d.note && (
                    <span className="mt-1 rounded-[12px] bg-[#FBEBD0] px-3 py-2 text-sm font-bold text-[#4A3A1E]">
                        Note: {d.note}
                    </span>
                )}
            </div>

            <div className="grid grid-cols-2 gap-2.5">
                <a
                    href={tel(d.phone)}
                    className="flex h-14 items-center justify-center gap-2 rounded-2xl border-[1.5px] border-ember-charcoal font-bold"
                >
                    <Phone className="size-5" aria-hidden="true" />
                    Call {first}
                </a>
                <a
                    href={d.map}
                    target="_blank"
                    rel="noreferrer"
                    className="flex h-14 items-center justify-center gap-2 rounded-2xl bg-ember-charcoal font-bold text-ember-cream"
                >
                    <Navigation className="size-5" aria-hidden="true" />
                    Open map
                </a>
            </div>

            <div
                className={cn(
                    'flex items-center gap-2.5 rounded-2xl px-4 py-3 font-bold',
                    d.collect
                        ? 'bg-[#FBE3D6] text-[#7A1F15]'
                        : 'bg-[#E3F0D8] text-ember-success',
                )}
            >
                {d.collect ? (
                    <>
                        <Banknote className="size-5" aria-hidden="true" />
                        Collect {d.collect} in cash
                    </>
                ) : (
                    <>
                        <CircleCheck className="size-5" aria-hidden="true" />
                        Paid already. Nothing to collect.
                    </>
                )}
            </div>

            <details className="text-sm">
                <summary className="cursor-pointer font-bold text-ember-link">
                    {d.items.length} {d.items.length === 1 ? 'item' : 'items'}{' '}
                    in the bag
                </summary>
                <ul className="mt-2 flex flex-col gap-1 text-ember-text">
                    {d.items.map((item, i) => (
                        <li key={i}>{item}</li>
                    ))}
                </ul>
            </details>

            {asking ? (
                <div
                    role="alertdialog"
                    aria-label={`Confirm ${d.number} delivered`}
                    className="flex flex-col gap-2.5 rounded-2xl border-2 border-ember-success p-3.5"
                >
                    <span className="font-bold">
                        Handed to {first}
                        {d.collect ? ` and collected ${d.collect}` : ''}?
                    </span>
                    <div className="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            onClick={() => setAsking(false)}
                            className="h-12 cursor-pointer rounded-xl border-[1.5px] border-[#DCCFBD] font-bold"
                        >
                            Not yet
                        </button>
                        <button
                            type="button"
                            disabled={busy}
                            onClick={done}
                            className="h-12 cursor-pointer rounded-xl bg-ember-success font-bold text-white disabled:opacity-60"
                        >
                            {busy ? 'Saving…' : 'Yes, delivered'}
                        </button>
                    </div>
                </div>
            ) : (
                <button
                    type="button"
                    onClick={() => setAsking(true)}
                    className="h-14 cursor-pointer rounded-2xl bg-ember-success text-lg font-bold text-white"
                >
                    Delivered
                </button>
            )}
        </article>
    );
}
