import { Head } from '@inertiajs/react';
import {
    Elements,
    PaymentElement,
    useElements,
    useStripe,
} from '@stripe/react-stripe-js';
import { loadStripe } from '@stripe/stripe-js';
import { Lock } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { money } from '@/lib/menu';
import { cardReturn } from '@/routes/reservations';

type Props = {
    reservation: {
        reference: string;
        partySize: number;
        when: string;
        noShowFee: number;
    };
    stripeKey: string;
    clientSecret: string;
    holdTableMinutes: number;
    freeCancelHours: number;
};

/** Saves a card with Stripe to hold a group booking. Nothing is charged here. */
export default function HoldCard({
    reservation,
    stripeKey,
    clientSecret,
    holdTableMinutes,
    freeCancelHours,
}: Props) {
    const stripe = useMemo(() => loadStripe(stripeKey), [stripeKey]);

    return (
        <>
            <Head title="Hold your table" />
            <main
                id="main"
                className="mx-auto flex max-w-[560px] flex-col gap-6 px-5 pt-12 pb-28"
            >
                <div className="flex flex-col gap-2">
                    <span className="text-sm font-bold tracking-[2px] text-ember-link uppercase">
                        Booking {reservation.reference}
                    </span>
                    <h1 className="font-display text-[40px] leading-[1.05] font-semibold">
                        Hold your table
                    </h1>
                    <p className="text-ember-text">
                        {reservation.partySize} guests · {reservation.when}
                    </p>
                </div>
                <div className="flex items-start gap-3 rounded-2xl bg-[#FBEBD0] px-4 py-3.5 text-sm leading-normal text-[#4A3A1E]">
                    <Lock
                        className="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <span>
                        <strong className="text-ember-charcoal">
                            Nothing is charged today.
                        </strong>{' '}
                        We only charge {money(reservation.noShowFee)} if nobody
                        arrives within {holdTableMinutes} minutes and you didn’t
                        cancel at least {freeCancelHours} hours before.
                    </span>
                </div>
                <Elements
                    stripe={stripe}
                    options={{
                        clientSecret,
                        appearance: {
                            theme: 'stripe',
                            variables: {
                                colorPrimary: '#E85D2A',
                                colorText: '#1C1A17',
                                borderRadius: '14px',
                                fontFamily: 'DM Sans, system-ui, sans-serif',
                            },
                        },
                    }}
                >
                    <HoldForm reference={reservation.reference} />
                </Elements>
            </main>
        </>
    );
}

function HoldForm({ reference }: { reference: string }) {
    const stripe = useStripe();
    const elements = useElements();
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const submit = async (e: FormEvent) => {
        e.preventDefault();

        if (!stripe || !elements) {
            return;
        }

        setBusy(true);
        setError(null);

        const result = await stripe.confirmSetup({
            elements,
            confirmParams: {
                return_url: new URL(
                    cardReturn.url(reference),
                    window.location.origin,
                ).toString(),
            },
        });

        // Only reached when Stripe couldn't save the card (otherwise it redirects).
        setError(
            result.error?.message ??
                'We couldn’t save that card. Please try again.',
        );
        setBusy(false);
    };

    return (
        <form
            onSubmit={submit}
            className="flex flex-col gap-5 rounded-[28px] border border-ember-line bg-white p-6 md:p-7"
        >
            <PaymentElement />
            {error && (
                <p
                    role="alert"
                    className="rounded-[14px] bg-[#FBE3D6] px-3.5 py-3 text-sm font-bold text-[#7A1F15]"
                >
                    {error}
                </p>
            )}
            <button
                type="submit"
                disabled={!stripe || busy}
                className="h-[60px] cursor-pointer rounded-full bg-ember-flame text-[17px] font-bold text-ember-charcoal disabled:cursor-not-allowed disabled:opacity-60"
            >
                {busy ? 'Saving card…' : 'Hold card & confirm'}
            </button>
            <span className="flex items-center justify-center gap-1.5 text-xs text-ember-caption">
                <Lock className="size-3.5" aria-hidden="true" />
                Card details go straight to Stripe.
            </span>
        </form>
    );
}
