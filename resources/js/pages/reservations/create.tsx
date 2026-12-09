import { Head, router } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { getJson } from '@/lib/http';
import { formatMinutes, money } from '@/lib/menu';
import { region } from '@/lib/region';
import { cn } from '@/lib/utils';
import { contact as contactRoute, home } from '@/routes';
import {
    availability as availabilityRoute,
    store,
} from '@/routes/reservations';

type DateOption = {
    date: string;
    top: string;
    day: string;
    month: string;
    long: string;
};
type Option = { value: string; label: string; hint?: string };
type Sitting = {
    label: string;
    slots: {
        minutes: number;
        available: boolean;
        reason: 'past' | 'full' | 'closed' | null;
    }[];
};

type Props = {
    dates: DateOption[];
    seating: Option[];
    occasions: Option[];
    contact: { name: string; email: string; phone: string | null } | null;
    rules: {
        online: boolean;
        maxParty: number;
        cardHoldFrom: number | null;
        feePerGuest: number;
        bookDaysAhead: number;
        freeCancelHours: number;
        holdTableMinutes: number;
    };
    restaurant: { address: string; phone: string; hours: string[] };
};

const telHref = (phone: string) => `tel:${phone.replace(/[^\d+]/g, '')}`;

export default function BookTable({
    dates,
    seating,
    occasions,
    contact,
    rules,
    restaurant,
}: Props) {
    const [party, setParty] = useState(2);
    const [date, setDate] = useState(dates[0]?.date ?? '');
    const [minutes, setMinutes] = useState<number | null>(null);
    const [sittings, setSittings] = useState<Sitting[] | null>(null);
    const [seat, setSeat] = useState(seating[0]?.value ?? 'any');
    const [occasion, setOccasion] = useState<string | null>(null);
    const [highChair, setHighChair] = useState(false);
    const [accessible, setAccessible] = useState(false);
    const [notes, setNotes] = useState('');
    const [name, setName] = useState(contact?.name ?? '');
    const [phone, setPhone] = useState(contact?.phone ?? '');
    const [email, setEmail] = useState(contact?.email ?? '');
    const [agreeHold, setAgreeHold] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    // Too big, or online booking is off: either way, they call.
    const bigParty = !rules.online || party > rules.maxParty;
    const needsCard =
        !bigParty && rules.cardHoldFrom !== null && party >= rules.cardHoldFrom;
    const feeTotal = money(rules.feePerGuest * party);
    const chosenDate = dates.find((d) => d.date === date);

    useEffect(() => {
        if (bigParty || !date) {
            return;
        }

        const controller = new AbortController();
        setSittings(null);

        getJson<{ sittings: Sitting[] }>(
            availabilityRoute.url({ query: { date, party: String(party) } }),
            controller.signal,
        )
            .then((res) => {
                setSittings(res.sittings);
                // Drop a picked time that no longer fits this party.
                setMinutes((m) =>
                    m !== null &&
                    res.sittings.some((s) =>
                        s.slots.some((x) => x.minutes === m && x.available),
                    )
                        ? m
                        : null,
                );
            })
            .catch(() => undefined);

        return () => controller.abort();
    }, [date, party, bigParty]);

    const anyOpen =
        sittings?.some((s) => s.slots.some((x) => x.available)) ?? true;

    const submit = () => {
        if (minutes === null) {
            setErrors({ minutes: 'Pick a time to continue.' });

            return;
        }

        setProcessing(true);
        router.post(
            store.url(),
            {
                party_size: party,
                date,
                minutes,
                seating: seat,
                occasion,
                high_chair: highChair,
                accessible,
                notes: notes || null,
                contact_name: name,
                contact_phone: phone,
                contact_email: email,
                agree_hold: needsCard ? agreeHold : null,
            },
            {
                preserveScroll: true,
                onError: (errs) => setErrors(errs as Record<string, string>),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const errorCount = Object.keys(errors).length;
    const cta = !contact
        ? 'Sign in to book'
        : minutes === null
          ? 'Pick a time'
          : `${needsCard ? 'Hold card & confirm' : 'Confirm'} · ${formatMinutes(minutes)}`;

    return (
        <>
            <Head title="Book a table" />

            <section className="relative overflow-hidden bg-ember-charcoal text-ember-cream">
                <img
                    src="/images/home/dining-room.jpg"
                    alt=""
                    className="absolute inset-0 size-full object-cover"
                />
                <div className="absolute inset-0 bg-[rgba(20,18,16,0.68)]" />
                <div className="relative mx-auto flex max-w-[1240px] flex-col gap-3.5 px-5 pt-16 pb-[72px] md:px-8 md:pt-[72px] md:pb-20">
                    <nav
                        aria-label="Breadcrumb"
                        className="text-sm text-[#CFC4B4]"
                    >
                        <a href={home().url} className="text-[#CFC4B4]">
                            Home
                        </a>{' '}
                        <span aria-hidden="true">/</span>{' '}
                        <span className="text-ember-gold">Reservations</span>
                    </nav>
                    <h1 className="font-display text-[clamp(40px,5vw,68px)] leading-[1.02] font-semibold">
                        Save your seat{' '}
                        <em className="font-normal text-ember-flame">
                            by the fire
                        </em>
                    </h1>
                    <p className="max-w-[560px] text-lg leading-relaxed text-[#E0D6C7]">
                        Book in under a minute. Free to reserve, and you can
                        cancel anytime.
                    </p>
                </div>
            </section>

            <main
                id="main"
                className="mx-auto flex max-w-[1240px] flex-col gap-8 px-5 pt-10 pb-28 md:px-8 lg:flex-row lg:items-start"
            >
                <div className="flex min-w-0 flex-1 flex-col gap-[18px]">
                    <Step
                        n={1}
                        title={
                            rules.online
                                ? 'How many guests?'
                                : 'Call us to book'
                        }
                    >
                        <div
                            role="group"
                            aria-label="Party size"
                            hidden={!rules.online}
                            className="grid grid-cols-5 gap-2 sm:grid-cols-9 [&[hidden]]:hidden"
                        >
                            {Array.from(
                                { length: rules.maxParty + 1 },
                                (_, i) => i + 1,
                            ).map((n) => (
                                <button
                                    key={n}
                                    type="button"
                                    aria-pressed={party === n}
                                    onClick={() => {
                                        setParty(n);
                                        setErrors({});
                                    }}
                                    className={chip(party === n)}
                                >
                                    {n > rules.maxParty
                                        ? `${rules.maxParty + 1}+`
                                        : n}
                                </button>
                            ))}
                        </div>
                        {bigParty && (
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-[#FBEBD0] p-4">
                                <span className="min-w-[200px] flex-1 text-sm leading-normal text-[#4A3A1E]">
                                    {rules.online ? (
                                        <>
                                            <strong>
                                                Groups of {rules.maxParty + 1}{' '}
                                                or more:
                                            </strong>{' '}
                                            we’ll plan a set menu or private
                                            room with you. Give us a call, or{' '}
                                            <a
                                                href={contactRoute.url({
                                                    query: {
                                                        topic: 'events',
                                                    },
                                                })}
                                                className="font-bold underline"
                                            >
                                                send an enquiry
                                            </a>
                                            .
                                        </>
                                    ) : (
                                        'Online booking is off right now. Give us a call and we’ll find you a table.'
                                    )}
                                </span>
                                <a
                                    href={telHref(restaurant.phone)}
                                    className="flex h-[46px] items-center rounded-full bg-ember-charcoal px-[18px] font-bold text-ember-cream"
                                >
                                    Call {restaurant.phone}
                                </a>
                            </div>
                        )}
                    </Step>

                    {!bigParty && (
                        <>
                            <Step n={2} title="Pick a date">
                                <div
                                    role="group"
                                    aria-label="Date"
                                    className="flex [scrollbar-width:none] gap-2 overflow-x-auto pb-1"
                                >
                                    {dates.map((d) => (
                                        <button
                                            key={d.date}
                                            type="button"
                                            aria-pressed={date === d.date}
                                            aria-label={d.long}
                                            onClick={() => setDate(d.date)}
                                            className={cn(
                                                chip(date === d.date),
                                                'flex w-[84px] flex-col items-center gap-0.5 py-2.5',
                                            )}
                                        >
                                            <span className="text-xs">
                                                {d.top}
                                            </span>
                                            <span className="font-display text-2xl leading-tight">
                                                {d.day}
                                            </span>
                                            <span className="text-xs font-medium">
                                                {d.month}
                                            </span>
                                        </button>
                                    ))}
                                </div>
                                <span className="text-xs text-ember-caption">
                                    Bookings open {rules.bookDaysAhead} days
                                    ahead.
                                </span>
                            </Step>

                            <Step
                                n={3}
                                title="Choose a time"
                                aside={
                                    <span className="flex items-center gap-1.5 text-xs text-ember-caption">
                                        <span className="size-3.5 rounded border-[1.5px] border-dashed border-[#DCCFBD] bg-[#F0E8DC]" />
                                        Fully booked
                                    </span>
                                }
                            >
                                {errors.minutes && (
                                    <span
                                        role="alert"
                                        className="text-[13px] font-bold text-ember-danger"
                                    >
                                        {errors.minutes}
                                    </span>
                                )}
                                {sittings === null ? (
                                    <p
                                        className="text-sm text-ember-text"
                                        aria-live="polite"
                                    >
                                        Checking tables…
                                    </p>
                                ) : (
                                    sittings.map((s) => (
                                        <div
                                            key={s.label}
                                            className="flex flex-col gap-2"
                                        >
                                            <span className="text-sm font-bold text-ember-text">
                                                {s.label}
                                            </span>
                                            <div
                                                role="group"
                                                aria-label={`${s.label} times`}
                                                className="grid grid-cols-3 gap-2 sm:grid-cols-6"
                                            >
                                                {s.slots.map((slot) => (
                                                    <button
                                                        key={slot.minutes}
                                                        type="button"
                                                        disabled={
                                                            !slot.available
                                                        }
                                                        aria-pressed={
                                                            minutes ===
                                                            slot.minutes
                                                        }
                                                        aria-label={`${formatMinutes(slot.minutes)}${slot.reason === 'full' ? ', fully booked' : slot.reason === 'closed' ? ', closed' : slot.reason === 'past' ? ', no longer available' : ''}`}
                                                        onClick={() => {
                                                            setMinutes(
                                                                slot.minutes,
                                                            );
                                                            setErrors((e) => ({
                                                                ...e,
                                                                minutes: '',
                                                            }));
                                                        }}
                                                        className={cn(
                                                            chip(
                                                                minutes ===
                                                                    slot.minutes,
                                                                !slot.available,
                                                            ),
                                                            'px-2',
                                                        )}
                                                    >
                                                        {formatMinutes(
                                                            slot.minutes,
                                                        )}
                                                    </button>
                                                ))}
                                            </div>
                                        </div>
                                    ))
                                )}
                                {!anyOpen && (
                                    <p className="rounded-[14px] bg-ember-cream p-3.5 text-sm text-ember-text">
                                        No tables left on this day. Try another
                                        date, or call us on {restaurant.phone}{' '}
                                        to join the waitlist.
                                    </p>
                                )}
                            </Step>

                            <Step n={4} title="Where would you like to sit?">
                                <div
                                    role="radiogroup"
                                    aria-label="Seating"
                                    className="grid gap-2.5 sm:grid-cols-2"
                                >
                                    {seating.map((s) => (
                                        <button
                                            key={s.value}
                                            type="button"
                                            role="radio"
                                            aria-checked={seat === s.value}
                                            onClick={() => setSeat(s.value)}
                                            className={cn(
                                                'flex cursor-pointer flex-col items-start gap-1 rounded-[18px] border-2 p-4 text-left',
                                                seat === s.value
                                                    ? 'border-ember-flame bg-[#FFF4EC]'
                                                    : 'border-[#E4D8C6] bg-white',
                                            )}
                                        >
                                            <span className="text-[15px] font-bold">
                                                {s.label}
                                            </span>
                                            <span className="text-xs text-ember-text">
                                                {s.hint}
                                            </span>
                                        </button>
                                    ))}
                                </div>
                                <span className="text-xs text-ember-caption">
                                    We’ll do our best to seat you where you
                                    prefer. It isn’t guaranteed.
                                </span>
                            </Step>

                            <Step n={5} title="Anything to celebrate?">
                                <div
                                    role="group"
                                    aria-label="Occasion"
                                    className="flex flex-wrap gap-2"
                                >
                                    {[
                                        { value: '', label: 'Just dinner' },
                                        ...occasions,
                                    ].map((o) => {
                                        const on = (occasion ?? '') === o.value;

                                        return (
                                            <button
                                                key={o.value || 'none'}
                                                type="button"
                                                aria-pressed={on}
                                                onClick={() =>
                                                    setOccasion(o.value || null)
                                                }
                                                className={cn(
                                                    'min-h-11 cursor-pointer rounded-full border-[1.5px] px-4 text-sm font-bold',
                                                    on
                                                        ? 'border-ember-flame bg-ember-flame'
                                                        : 'border-[#DCCFBD] bg-white',
                                                )}
                                            >
                                                {o.label}
                                            </button>
                                        );
                                    })}
                                </div>
                                <div className="flex flex-col gap-1">
                                    <Check
                                        checked={highChair}
                                        onChange={setHighChair}
                                    >
                                        We need a high chair
                                    </Check>
                                    <Check
                                        checked={accessible}
                                        onChange={setAccessible}
                                    >
                                        Wheelchair-accessible table
                                    </Check>
                                </div>
                                <label className="flex flex-col gap-1.5 text-sm font-medium">
                                    Special requests (optional)
                                    <textarea
                                        value={notes}
                                        onChange={(e) =>
                                            setNotes(
                                                e.target.value.slice(0, 300),
                                            )
                                        }
                                        rows={3}
                                        placeholder="Allergies, a cake for the table, a quiet corner…"
                                        className="resize-none rounded-[14px] border-[1.5px] border-[#D9CCB9] bg-white px-4 py-3.5 text-base"
                                    />
                                </label>
                            </Step>

                            <Step n={6} title="Your details">
                                {contact ? (
                                    <>
                                        <p className="text-sm text-ember-text">
                                            Booking as{' '}
                                            <strong className="text-ember-charcoal">
                                                {contact.name}
                                            </strong>
                                            . Filled in from your account;
                                            change anything for this booking.
                                        </p>
                                        <div className="grid gap-3.5 md:grid-cols-3">
                                            <Field
                                                label="Full name"
                                                error={errors.contact_name}
                                            >
                                                <input
                                                    autoComplete="name"
                                                    value={name}
                                                    onChange={(e) =>
                                                        setName(e.target.value)
                                                    }
                                                    className={input(
                                                        !!errors.contact_name,
                                                    )}
                                                />
                                            </Field>
                                            <Field
                                                label="Phone"
                                                error={errors.contact_phone}
                                            >
                                                <input
                                                    type="tel"
                                                    autoComplete="tel"
                                                    value={phone}
                                                    onChange={(e) =>
                                                        setPhone(e.target.value)
                                                    }
                                                    placeholder={region().phoneExample}
                                                    className={input(
                                                        !!errors.contact_phone,
                                                    )}
                                                />
                                            </Field>
                                            <Field
                                                label="Email"
                                                error={errors.contact_email}
                                            >
                                                <input
                                                    type="email"
                                                    autoComplete="email"
                                                    value={email}
                                                    onChange={(e) =>
                                                        setEmail(e.target.value)
                                                    }
                                                    className={input(
                                                        !!errors.contact_email,
                                                    )}
                                                />
                                            </Field>
                                        </div>
                                    </>
                                ) : (
                                    <p className="rounded-2xl bg-ember-cream p-4 text-sm text-ember-text">
                                        Sign in or create an account to book.
                                        Your details are filled in from it, and
                                        you can see and cancel your bookings any
                                        time.
                                    </p>
                                )}
                                <span className="text-xs text-ember-caption">
                                    We hold tables for {rules.holdTableMinutes}{' '}
                                    minutes. Please cancel at least{' '}
                                    {rules.freeCancelHours} hours ahead if your
                                    plans change.
                                </span>
                            </Step>

                            {needsCard && (
                                <Step n={7} title="Hold your table">
                                    <div className="flex items-start gap-3 rounded-2xl bg-[#FBEBD0] px-4 py-3.5 text-sm leading-normal text-[#4A3A1E]">
                                        <Lock
                                            className="mt-0.5 size-4 shrink-0"
                                            aria-hidden="true"
                                        />
                                        <span>
                                            For groups of {rules.cardHoldFrom}{' '}
                                            or more we hold a card.{' '}
                                            <strong className="text-ember-charcoal">
                                                Nothing is charged today.
                                            </strong>{' '}
                                            We only charge {feeTotal} (
                                            {money(rules.feePerGuest)} per
                                            guest) if nobody arrives within{' '}
                                            {rules.holdTableMinutes} minutes and
                                            you didn’t cancel at least{' '}
                                            {rules.freeCancelHours} hours
                                            before. You’ll add the card securely
                                            on the next step.
                                        </span>
                                    </div>
                                    <Check
                                        checked={agreeHold}
                                        onChange={setAgreeHold}
                                    >
                                        I agree to the no-show policy. I can
                                        cancel free up to{' '}
                                        {rules.freeCancelHours} hours before.
                                    </Check>
                                    {errors.agree_hold && (
                                        <span
                                            role="alert"
                                            className="text-[13px] font-bold text-ember-danger"
                                        >
                                            {errors.agree_hold}
                                        </span>
                                    )}
                                </Step>
                            )}
                        </>
                    )}
                </div>

                <aside
                    aria-label="Your booking"
                    className="flex w-full flex-col gap-4 lg:sticky lg:top-6 lg:w-[360px] lg:shrink-0"
                >
                    <div className="overflow-hidden rounded-[28px] bg-ember-charcoal text-ember-cream">
                        <img
                            src="/images/home/candlelit-table.jpg"
                            alt="Candlelit table set for dinner"
                            className="block h-40 w-full object-cover"
                        />
                        <div className="flex flex-col gap-3.5 p-6">
                            <h2 className="font-display text-2xl font-semibold">
                                Your booking
                            </h2>
                            <dl className="flex flex-col gap-2.5 text-[15px]">
                                <Row
                                    label="Guests"
                                    value={
                                        bigParty
                                            ? rules.online
                                                ? `${rules.maxParty + 1}+ guests`
                                                : '—'
                                            : `${party} ${party === 1 ? 'guest' : 'guests'}`
                                    }
                                />
                                <Row
                                    label="Date"
                                    value={chosenDate?.long ?? '—'}
                                />
                                <Row
                                    label="Time"
                                    value={
                                        minutes === null
                                            ? 'Pick a time'
                                            : formatMinutes(minutes)
                                    }
                                    highlight
                                />
                                <Row
                                    label="Seating"
                                    value={
                                        seating.find((s) => s.value === seat)
                                            ?.label ?? ''
                                    }
                                />
                                {occasion && (
                                    <Row
                                        label="Occasion"
                                        value={
                                            occasions.find(
                                                (o) => o.value === occasion,
                                            )?.label ?? ''
                                        }
                                    />
                                )}
                            </dl>
                            {errorCount > 0 &&
                                Object.values(errors).some(Boolean) && (
                                    <div
                                        role="alert"
                                        className="rounded-xl bg-[#FBE3D6] px-3 py-2.5 text-sm font-bold text-[#7A1F15]"
                                    >
                                        {errors.minutes ||
                                            'Please check the highlighted details.'}
                                    </div>
                                )}
                            {bigParty ? (
                                <a
                                    href={telHref(restaurant.phone)}
                                    className="flex h-[58px] items-center justify-center rounded-full bg-ember-flame text-base font-bold text-ember-charcoal"
                                >
                                    Call to book
                                </a>
                            ) : (
                                <button
                                    type="button"
                                    onClick={submit}
                                    disabled={processing}
                                    className="h-[58px] cursor-pointer rounded-full bg-ember-flame text-base font-bold text-ember-charcoal disabled:opacity-60"
                                >
                                    {processing ? 'Booking…' : cta}
                                </button>
                            )}
                            <span className="text-center text-xs text-[#CFC4B4]">
                                {needsCard
                                    ? `Card held, not charged · ${feeTotal} only for a no-show`
                                    : 'Free to book'}
                            </span>
                        </div>
                    </div>
                    <div className="flex flex-col gap-2.5 rounded-3xl border border-ember-line bg-white p-[22px] text-sm text-ember-text">
                        <span className="text-base font-bold text-ember-charcoal">
                            Good to know
                        </span>
                        <span>
                            <strong className="text-ember-charcoal">
                                Hours:
                            </strong>{' '}
                            {restaurant.hours.join(' · ')}
                        </span>
                        <span>
                            <strong className="text-ember-charcoal">
                                Address:
                            </strong>{' '}
                            {restaurant.address}
                        </span>
                        <span>
                            <strong className="text-ember-charcoal">
                                Private dining:
                            </strong>{' '}
                            for bigger groups,{' '}
                            <a
                                href={telHref(restaurant.phone)}
                                className="font-bold text-ember-link"
                            >
                                call to enquire
                            </a>
                            .
                        </span>
                    </div>
                </aside>
            </main>
        </>
    );
}

function chip(on: boolean, disabled = false): string {
    return cn(
        'min-h-12 shrink-0 rounded-2xl border-[1.5px] text-[15px] font-bold',
        disabled
            ? 'cursor-not-allowed border-dashed border-[#DCCFBD] bg-[#F0E8DC] text-[#A89A88] line-through'
            : on
              ? 'cursor-pointer border-ember-charcoal bg-ember-charcoal text-ember-cream'
              : 'cursor-pointer border-[#DCCFBD] bg-white text-ember-charcoal hover:border-ember-charcoal',
    );
}

function input(invalid: boolean): string {
    return cn(
        'h-[52px] w-full rounded-[14px] border-[1.5px] bg-white px-4 text-base',
        invalid ? 'border-ember-danger' : 'border-[#D9CCB9]',
    );
}

function Step({
    n,
    title,
    aside,
    children,
}: {
    n: number;
    title: string;
    aside?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section
            aria-labelledby={`r${n}`}
            className="flex flex-col gap-3.5 rounded-3xl border border-ember-line bg-white p-[26px]"
        >
            <div className="flex flex-wrap items-center justify-between gap-2.5">
                <h2
                    id={`r${n}`}
                    className="flex items-center gap-2.5 font-display text-[22px] font-semibold"
                >
                    <span className="flex size-[30px] items-center justify-center rounded-full bg-ember-charcoal font-sans text-sm text-ember-gold">
                        {n}
                    </span>
                    {title}
                </h2>
                {aside}
            </div>
            {children}
        </section>
    );
}

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <label className="flex flex-col gap-1.5 text-sm font-medium">
            {label}
            {children}
            {error && (
                <span className="text-[13px] text-ember-danger">{error}</span>
            )}
        </label>
    );
}

function Check({
    checked,
    onChange,
    children,
}: {
    checked: boolean;
    onChange: (v: boolean) => void;
    children: ReactNode;
}) {
    return (
        <label className="flex min-h-10 cursor-pointer items-center gap-2.5 text-sm">
            <input
                type="checkbox"
                checked={checked}
                onChange={(e) => onChange(e.target.checked)}
                className="size-5 shrink-0 accent-ember-flame"
            />
            <span>{children}</span>
        </label>
    );
}

function Row({
    label,
    value,
    highlight = false,
}: {
    label: string;
    value: string;
    highlight?: boolean;
}) {
    return (
        <div className="flex justify-between gap-2.5">
            <dt className="text-[#CFC4B4]">{label}</dt>
            <dd
                className={cn(
                    'text-right font-bold',
                    highlight && 'text-ember-gold',
                )}
            >
                {value}
            </dd>
        </div>
    );
}
