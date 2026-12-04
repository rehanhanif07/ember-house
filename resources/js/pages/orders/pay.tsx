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
import { paymentReturn } from '@/routes/orders';

type Props = {
    order: { number: string; total: number };
    stripeKey: string;
    clientSecret: string;
    /** Shows saved cards and "save for next time" in Stripe's form. */
    customerSessionSecret: string | null;
};

/**
 * Card, Apple Pay and Google Pay through Stripe's Payment Element.
 * Card details are typed into Stripe's own fields and never reach our server.
 */
export default function OrderPay({
    order,
    stripeKey,
    clientSecret,
    customerSessionSecret,
}: Props) {
    const stripe = useMemo(() => loadStripe(stripeKey), [stripeKey]);

    return (
        <>
            <Head title="Payment" />
            <main
                id="main"
                className="mx-auto flex max-w-[560px] flex-col gap-6 px-5 pt-12 pb-28"
            >
                <div className="flex flex-col gap-2">
                    <span className="text-sm font-bold tracking-[2px] text-ember-link uppercase">
                        Order {order.number}
                    </span>
                    <h1 className="font-display text-[40px] leading-[1.05] font-semibold">
                        Pay {money(order.total)}
                    </h1>
                    <p className="text-ember-text">
                        Your order goes to the kitchen as soon as the payment
                        goes through.
                    </p>
                </div>
                <Elements
                    stripe={stripe}
                    options={{
                        clientSecret,
                        ...(customerSessionSecret
                            ? {
                                  customerSessionClientSecret:
                                      customerSessionSecret,
                              }
                            : {}),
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
                    <PayForm order={order} />
                </Elements>
            </main>
        </>
    );
}

function PayForm({ order }: { order: Props['order'] }) {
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

        const result = await stripe.confirmPayment({
            elements,
            confirmParams: {
                return_url: new URL(
                    paymentReturn.url(order.number),
                    window.location.origin,
                ).toString(),
            },
        });

        // Only reached when the payment couldn't be confirmed (otherwise Stripe redirects).
        setError(
            result.error?.message ??
                'The payment didn’t go through. Please try again.',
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
                {busy ? 'Paying…' : `Pay ${money(order.total)}`}
            </button>
            <span className="flex items-center justify-center gap-1.5 text-xs text-ember-caption">
                <Lock className="size-3.5" aria-hidden="true" />
                Payments are processed by Stripe.
            </span>
        </form>
    );
}
