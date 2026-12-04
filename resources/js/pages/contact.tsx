import { Head, Link, useForm } from '@inertiajs/react';
import { Check, Mail, MapPin, Phone } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { RestaurantMap } from '@/components/site/restaurant-map';
import type { MapPin as RestaurantPin } from '@/components/site/restaurant-map';
import { cn } from '@/lib/utils';
import { home, policies } from '@/routes';
import { send } from '@/routes/contact';

type Props = {
    topics: Record<string, string>;
    topic: string | null;
    order: string | null;
    contact: { name: string; email: string; phone: string };
    status: { open: boolean; label: string };
    week: { day: string; time: string; today: boolean }[];
    holidays: { name: string; date: string; time: string }[];
    lastOrderBefore: number;
    /** A sentence about where we deliver, or null for the usual answer. */
    deliveryArea: string | null;
    /** The live map, once the restaurant's pin is set in Hours & delivery. */
    map: RestaurantPin | null;
    restaurant: {
        address: string;
        cityLine: string;
        phone: string;
        email: string;
        social: Record<string, string>;
    };
};

const PLACEHOLDERS: Record<string, string> = {
    general: 'How can we help?',
    feedback: 'Tell us what happened. We read every message.',
    events: 'Date, number of guests, and what you have in mind',
    lost: 'What did you leave behind, and when did you visit?',
    careers: 'Which role interests you? Tell us a little about yourself.',
    press: 'Your outlet, deadline and what you are working on',
};

const inputClass = (bad?: string) =>
    cn(
        'w-full min-w-0 rounded-[14px] border-[1.5px] bg-white px-4 text-base outline-ember-flame',
        bad ? 'border-ember-danger' : 'border-[#D9CCB9]',
    );

const card = 'rounded-3xl border border-ember-line bg-white';

export default function Contact({
    topics,
    topic,
    order,
    contact,
    status,
    week,
    holidays,
    lastOrderBefore,
    deliveryArea,
    map,
    restaurant,
}: Props) {
    const destination = map
        ? `${map.lat},${map.lng}`
        : `${restaurant.address.split(',')[0]}, ${restaurant.cityLine}`;
    const directions = `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(destination)}`;
    const social = Object.entries(restaurant.social);

    return (
        <>
            <Head title="Contact" />

            <section className="bg-ember-charcoal text-ember-cream">
                <div className="mx-auto flex max-w-[1240px] flex-wrap items-end justify-between gap-6 px-5 pt-12 pb-14 md:px-8 md:pt-16 md:pb-[72px]">
                    <div className="flex max-w-[640px] flex-col gap-3.5">
                        <nav
                            aria-label="Breadcrumb"
                            className="text-sm text-[#CFC4B4]"
                        >
                            <Link href={home()} className="underline">
                                Home
                            </Link>{' '}
                            <span aria-hidden="true">/</span>{' '}
                            <span className="text-ember-gold">Contact</span>
                        </nav>
                        <h1 className="font-display text-[clamp(44px,5vw,68px)] leading-[1.02] font-semibold">
                            Come say{' '}
                            <em className="font-normal text-ember-flame">
                                hello
                            </em>
                        </h1>
                        <p className="text-lg leading-relaxed text-[#E0D6C7]">
                            Questions, feedback or planning something big? We’d
                            love to hear from you.
                        </p>
                    </div>
                    <StatusPill status={status} />
                </div>
            </section>

            <main
                id="main"
                className="mx-auto flex max-w-[1240px] flex-col gap-8 px-5 pt-10 pb-[104px] md:px-8"
            >
                <div className="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
                    <Way
                        href={directions}
                        icon={<MapPin className="size-[22px]" />}
                        iconClass="bg-ember-flame"
                        label="Visit us"
                        title={restaurant.address.split(',')[0]}
                        detail={restaurant.cityLine}
                        action="Get directions"
                    />
                    <Way
                        href={`tel:${restaurant.phone.replace(/[^\d+]/g, '')}`}
                        icon={<Phone className="size-[22px]" />}
                        iconClass="bg-ember-charcoal text-ember-gold"
                        label="Call us"
                        title={restaurant.phone}
                        detail="Orders, bookings and questions"
                        action="Call now"
                    />
                    <Way
                        href={`mailto:${restaurant.email}`}
                        icon={<Mail className="size-[22px]" />}
                        iconClass="bg-ember-gold"
                        label="Email us"
                        title={restaurant.email}
                        detail="We reply within 1 business day"
                        action="Send an email"
                    />
                </div>

                <div className="grid items-start gap-7 lg:grid-cols-2">
                    <div className="flex min-w-0 flex-col gap-5">
                        <section
                            aria-label="Map and directions"
                            className={cn(card, 'overflow-hidden')}
                        >
                            {map ? (
                                <RestaurantMap
                                    pin={map}
                                    label={`Map of Ember House, ${restaurant.address}`}
                                    fallback={<MapDrawing />}
                                />
                            ) : (
                                <MapDrawing />
                            )}
                            <div className="grid gap-4 p-5 sm:grid-cols-3">
                                <Note title="By car">
                                    Free lot behind the restaurant, entrance on
                                    3rd Avenue. Two accessible spaces by the
                                    side door.
                                </Note>
                                <Note title="By bus">
                                    Routes 4 and 11 stop at Market and 3rd, a
                                    1-minute walk.
                                </Note>
                                <Note title="Accessibility">
                                    Step-free entrance, accessible restroom and
                                    wide aisles throughout.
                                </Note>
                            </div>
                            <div className="px-5 pb-5">
                                <a
                                    href={directions}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="flex h-[50px] items-center justify-center rounded-full bg-ember-charcoal font-bold text-ember-cream"
                                >
                                    Open in Google Maps
                                </a>
                            </div>
                        </section>

                        <section
                            aria-labelledby="c-hours"
                            className={cn(card, 'flex flex-col gap-3 p-6')}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2.5">
                                <h2
                                    id="c-hours"
                                    className="font-display text-2xl font-semibold"
                                >
                                    Opening hours
                                </h2>
                                <StatusPill status={status} small />
                            </div>
                            <dl className="flex flex-col gap-0.5">
                                {week.map((d) => (
                                    <div
                                        key={d.day}
                                        className={cn(
                                            'flex justify-between gap-3 rounded-xl px-3 py-2.5 text-[15px]',
                                            d.today
                                                ? 'bg-[#FBE3D6] font-bold'
                                                : 'text-ember-text',
                                        )}
                                    >
                                        <dt>
                                            {d.day}
                                            {d.today && ' · Today'}
                                        </dt>
                                        <dd>{d.time}</dd>
                                    </div>
                                ))}
                            </dl>
                            <span className="text-[13px] text-ember-caption">
                                Online orders stop {lastOrderBefore} minutes
                                before closing, and by 11:45 pm at the latest.
                            </span>
                            {holidays.length > 0 && (
                                <div className="flex flex-col gap-1.5 border-t border-dashed border-[#DCCFBD] pt-3">
                                    <h3 className="text-[15px] font-bold">
                                        Holiday hours
                                    </h3>
                                    {holidays.map((h) => (
                                        <div
                                            key={h.date}
                                            className="flex justify-between gap-3 px-3 py-1 text-sm text-ember-text"
                                        >
                                            <span>
                                                {h.name} · {h.date}
                                            </span>
                                            <strong className="text-ember-charcoal">
                                                {h.time}
                                            </strong>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </section>
                    </div>

                    <div className="flex min-w-0 flex-col gap-5">
                        <MessageForm
                            topics={topics}
                            topic={topic}
                            order={order}
                            contact={contact}
                        />
                        {social.length > 0 && (
                            <div className="flex flex-wrap items-center justify-between gap-3.5 rounded-3xl bg-ember-charcoal p-6 text-ember-cream">
                                <div className="flex flex-col gap-1">
                                    <span className="text-[17px] font-bold">
                                        Follow along
                                    </span>
                                    <span className="text-sm text-[#CFC4B4]">
                                        New dishes and weekly specials, first.
                                    </span>
                                </div>
                                <div className="flex flex-wrap gap-2.5">
                                    {social.map(([name, url]) => (
                                        <a
                                            key={name}
                                            href={url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="flex min-h-11 items-center rounded-full border border-[#3A352F] px-4 text-sm font-bold"
                                        >
                                            {name}
                                        </a>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                </div>

                <section
                    aria-labelledby="c-faq"
                    className="flex flex-col gap-3.5"
                >
                    <h2
                        id="c-faq"
                        className="font-display text-[32px] font-semibold"
                    >
                        Common questions
                    </h2>
                    <div className="flex flex-col gap-2.5">
                        <Question q="Do you take walk-ins?" open>
                            Yes. About half our tables are kept for walk-ins. On
                            Friday and Saturday evenings we recommend booking
                            ahead.
                        </Question>
                        <Question q="Is there parking?">
                            Free parking is available in the lot behind the
                            restaurant, with two accessible spaces by the side
                            entrance. Street parking on Market Street is free
                            after 6 pm.
                        </Question>
                        <Question q="Is the food halal?">
                            All our meat is certified halal. We do not serve
                            pork, and alcohol-free drinks are always available.
                        </Question>
                        <Question q="Can you handle allergies?">
                            Tell your server or add a note when you order. We
                            cannot guarantee a dish is completely free of an
                            allergen. Check the{' '}
                            <Link
                                href={policies('allergens')}
                                className="font-bold text-ember-link underline"
                            >
                                allergen guide
                            </Link>
                            .
                        </Question>
                        <Question q="Where do you deliver?">
                            {deliveryArea ??
                                'We deliver around Springfield. Fees are shown at checkout. If you’re further out, call us first.'}
                        </Question>
                    </div>
                </section>
            </main>
        </>
    );
}

function MessageForm({
    topics,
    topic,
    order,
    contact,
}: Pick<Props, 'topics' | 'topic' | 'order' | 'contact'>) {
    const [sentTo, setSentTo] = useState<string | null>(null);
    const form = useForm({
        topic: order ? 'feedback' : (topic ?? 'general'),
        ...contact,
        order_number: order ?? '',
        message: '',
        event_date: '',
        guests: '',
        // Hidden from people; see ContactController.
        website: '',
    });
    const { data, setData, errors } = form;
    const errorCount = Object.keys(errors).length;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            order_number: d.topic === 'feedback' ? d.order_number : '',
            event_date: d.topic === 'events' ? d.event_date : '',
            guests: d.topic === 'events' ? d.guests : '',
        }));
        form.post(send.url(), {
            preserveScroll: true,
            onSuccess: () => setSentTo(data.email),
        });
    };

    if (sentTo) {
        return (
            <section
                role="status"
                className={cn(
                    card,
                    'flex flex-col items-center gap-3.5 px-6 py-12 text-center',
                )}
            >
                <span className="flex size-[76px] items-center justify-center rounded-full bg-ember-flame">
                    <Check
                        className="size-9"
                        strokeWidth={2.4}
                        aria-hidden="true"
                    />
                </span>
                <h2 className="font-display text-2xl font-semibold">
                    Thanks, {data.name.trim().split(' ')[0]}. Message sent.
                </h2>
                <p className="text-[15px] leading-normal text-ember-text">
                    Your message about <strong>{topics[data.topic]}</strong> is
                    with our team. We’ll reply to {sentTo} within 1 business
                    day.
                </p>
                <button
                    type="button"
                    onClick={() => {
                        setData({ ...data, message: '', order_number: '' });
                        setSentTo(null);
                    }}
                    className="h-12 cursor-pointer rounded-full border-[1.5px] border-ember-charcoal px-[22px] font-bold"
                >
                    Send another message
                </button>
            </section>
        );
    }

    return (
        <section
            aria-labelledby="c-form"
            className={cn(card, 'p-5 md:p-[26px]')}
        >
            <form
                onSubmit={submit}
                noValidate
                className="flex flex-col gap-4 text-sm"
            >
                <div className="flex flex-col gap-1.5">
                    <h2
                        id="c-form"
                        className="font-display text-2xl font-semibold"
                    >
                        Send us a message
                    </h2>
                    <span className="text-ember-text">
                        We reply within 1 business day. For anything urgent
                        about a live order, please call.
                    </span>
                </div>
                <div className="flex flex-col gap-2">
                    <span className="font-medium">What is it about?</span>
                    <div
                        role="group"
                        aria-label="Topic"
                        className="flex flex-wrap gap-2"
                    >
                        {Object.entries(topics).map(([key, label]) => (
                            <button
                                key={key}
                                type="button"
                                aria-pressed={data.topic === key}
                                onClick={() => setData('topic', key)}
                                className={cn(
                                    'min-h-11 cursor-pointer rounded-full border-[1.5px] px-4 font-bold',
                                    data.topic === key
                                        ? 'border-ember-charcoal bg-ember-charcoal text-ember-cream'
                                        : 'border-[#DCCFBD] bg-white',
                                )}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                </div>
                {data.topic === 'events' && (
                    <p className="rounded-[14px] bg-[#FBEBD0] px-3.5 py-3 text-[#4A3A1E]">
                        We cater for 15 to 300 guests and have private rooms for
                        10 to 40. Include your date and guest count and we’ll
                        send options.
                    </p>
                )}
                <div className="grid gap-3.5 sm:grid-cols-2">
                    <FormField label="Full name" error={errors.name}>
                        <input
                            type="text"
                            autoComplete="name"
                            maxLength={120}
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            aria-invalid={!!errors.name}
                            placeholder="Ayesha Khan"
                            className={cn(inputClass(errors.name), 'h-[52px]')}
                        />
                    </FormField>
                    <FormField label="Email" error={errors.email}>
                        <input
                            type="email"
                            autoComplete="email"
                            maxLength={190}
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            aria-invalid={!!errors.email}
                            placeholder="you@email.com"
                            className={cn(inputClass(errors.email), 'h-[52px]')}
                        />
                    </FormField>
                    <FormField label="Phone (optional)" error={errors.phone}>
                        <input
                            type="tel"
                            autoComplete="tel"
                            maxLength={30}
                            value={data.phone}
                            onChange={(e) => setData('phone', e.target.value)}
                            aria-invalid={!!errors.phone}
                            placeholder="(555) 010-2030"
                            className={cn(inputClass(errors.phone), 'h-[52px]')}
                        />
                    </FormField>
                    {data.topic === 'events' && (
                        <>
                            <FormField
                                label="Event date (optional)"
                                error={errors.event_date}
                            >
                                <input
                                    type="date"
                                    value={data.event_date}
                                    onChange={(e) =>
                                        setData('event_date', e.target.value)
                                    }
                                    aria-invalid={!!errors.event_date}
                                    className={cn(
                                        inputClass(errors.event_date),
                                        'h-[52px]',
                                    )}
                                />
                            </FormField>
                            <FormField
                                label="Guests (optional)"
                                error={errors.guests}
                            >
                                <input
                                    type="text"
                                    inputMode="numeric"
                                    maxLength={4}
                                    value={data.guests}
                                    onChange={(e) =>
                                        setData(
                                            'guests',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    aria-invalid={!!errors.guests}
                                    placeholder="24"
                                    className={cn(
                                        inputClass(errors.guests),
                                        'h-[52px]',
                                    )}
                                />
                            </FormField>
                        </>
                    )}
                    {data.topic === 'feedback' && (
                        <FormField
                            label="Order number (optional)"
                            error={errors.order_number}
                        >
                            <input
                                type="text"
                                maxLength={20}
                                value={data.order_number}
                                onChange={(e) =>
                                    setData(
                                        'order_number',
                                        e.target.value.toUpperCase(),
                                    )
                                }
                                placeholder="EH-10045"
                                className={cn(inputClass(), 'h-[52px]')}
                            />
                        </FormField>
                    )}
                </div>
                <div aria-hidden="true" className="hidden">
                    <input
                        type="text"
                        name="website"
                        tabIndex={-1}
                        autoComplete="off"
                        value={data.website}
                        onChange={(e) => setData('website', e.target.value)}
                    />
                </div>
                <FormField label="Message" error={errors.message}>
                    <textarea
                        rows={5}
                        maxLength={1000}
                        value={data.message}
                        onChange={(e) => setData('message', e.target.value)}
                        aria-invalid={!!errors.message}
                        placeholder={PLACEHOLDERS[data.topic]}
                        className={cn(
                            inputClass(errors.message),
                            'min-h-[140px] resize-y py-3.5',
                        )}
                    />
                    <span className="self-end text-xs font-normal text-ember-caption">
                        {data.message.length}/1000
                    </span>
                </FormField>
                {errorCount > 0 && (
                    <span role="alert" className="font-bold text-ember-danger">
                        {errorCount === 1
                            ? 'Please fix 1 field.'
                            : `Please fix ${errorCount} fields.`}
                    </span>
                )}
                <button
                    type="submit"
                    disabled={form.processing}
                    className="h-14 cursor-pointer self-start rounded-full bg-ember-flame px-8 text-base font-bold text-ember-charcoal disabled:opacity-60"
                >
                    {form.processing ? 'Sending…' : 'Send message'}
                </button>
            </form>
        </section>
    );
}

function FormField({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <label className="flex flex-col gap-1.5 font-medium">
            {label}
            {children}
            {error && (
                <span className="text-[13px] font-normal text-ember-danger">
                    {error}
                </span>
            )}
        </label>
    );
}

function StatusPill({
    status,
    small = false,
}: {
    status: Props['status'];
    small?: boolean;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-2 rounded-full font-bold',
                small ? 'px-3 py-1.5 text-[13px]' : 'px-4 py-2.5 text-[15px]',
                status.open
                    ? 'bg-[#E3F0D8] text-ember-success'
                    : 'bg-[#FBE3D6] text-[#8F3212]',
            )}
        >
            <span
                aria-hidden="true"
                className={cn(
                    'size-2 rounded-full',
                    status.open ? 'bg-ember-success' : 'bg-ember-danger',
                )}
            />
            {status.label}
        </span>
    );
}

function Way({
    href,
    icon,
    iconClass,
    label,
    title,
    detail,
    action,
}: {
    href: string;
    icon: ReactNode;
    iconClass: string;
    label: string;
    title: string;
    detail: string;
    action: string;
}) {
    return (
        <a
            href={href}
            className="flex items-start gap-3.5 rounded-[22px] border border-ember-line bg-white p-5 hover:border-ember-flame"
        >
            <span
                aria-hidden="true"
                className={cn(
                    'flex size-12 shrink-0 items-center justify-center rounded-[14px]',
                    iconClass,
                )}
            >
                {icon}
            </span>
            <span className="flex min-w-0 flex-col gap-[3px] text-sm text-ember-text">
                <span className="text-[13px] text-ember-caption">{label}</span>
                <span className="text-base font-bold [overflow-wrap:anywhere] text-ember-charcoal">
                    {title}
                </span>
                <span>{detail}</span>
                <span className="mt-1 font-bold text-ember-link">
                    {action} →
                </span>
            </span>
        </a>
    );
}

function Note({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-1">
            <span className="text-[15px] font-bold">{title}</span>
            <span className="text-sm leading-normal text-ember-text">
                {children}
            </span>
        </div>
    );
}

function Question({
    q,
    open = false,
    children,
}: {
    q: string;
    open?: boolean;
    children: ReactNode;
}) {
    return (
        <details
            open={open}
            className="group overflow-hidden rounded-[18px] border border-ember-line bg-white"
        >
            <summary className="flex min-h-[60px] cursor-pointer list-none items-center justify-between gap-3 px-5 font-bold [&::-webkit-details-marker]:hidden">
                {q}
                <span
                    aria-hidden="true"
                    className="flex size-8 shrink-0 items-center justify-center rounded-full bg-ember-cream text-xl"
                >
                    <span className="group-open:hidden">+</span>
                    <span className="hidden group-open:inline">−</span>
                </span>
            </summary>
            <p className="px-5 pb-[18px] text-[15px] leading-relaxed text-ember-text">
                {children}
            </p>
        </details>
    );
}

/** A drawing from the design, not a live map. */
function MapDrawing() {
    return (
        <div className="relative aspect-[800/440] w-full overflow-hidden bg-[#EFE6D6]">
            <svg
                viewBox="0 0 800 440"
                className="absolute inset-0 size-full"
                role="img"
                aria-label="Map showing Ember House on Market Street, next to the park and a free parking lot behind it"
            >
                <path
                    d="M0 400 C 200 370, 300 430, 480 400 S 700 370, 800 390 L 800 440 L 0 440 Z"
                    fill="#D3E2E6"
                />
                <g fill="#E4D9C5">
                    <rect x="40" y="40" width="200" height="120" rx="12" />
                    <rect x="540" y="40" width="220" height="120" rx="12" />
                    <rect x="40" y="200" width="200" height="130" rx="12" />
                    <rect x="280" y="200" width="220" height="130" rx="12" />
                    <rect x="540" y="200" width="220" height="130" rx="12" />
                </g>
                <rect
                    x="280"
                    y="40"
                    width="220"
                    height="120"
                    rx="12"
                    fill="#D7E4C3"
                />
                <rect
                    x="300"
                    y="250"
                    width="180"
                    height="62"
                    rx="8"
                    fill="#CDBFAB"
                />
                <g stroke="#FFFFFF" strokeWidth="22" strokeLinecap="round">
                    <line x1="0" y1="180" x2="800" y2="180" />
                    <line x1="0" y1="350" x2="800" y2="350" />
                    <line x1="260" y1="0" x2="260" y2="370" />
                    <line x1="520" y1="0" x2="520" y2="370" />
                </g>
            </svg>
            <span
                aria-hidden="true"
                className="absolute top-[64%] left-1/2 -translate-1/2 rounded-md bg-ember-charcoal px-2 py-1 text-[11px] font-bold whitespace-nowrap text-ember-cream"
            >
                P · Free parking
            </span>
            <span
                aria-hidden="true"
                className="absolute top-[40.9%] left-[82%] -translate-1/2 rounded-md bg-white px-2 py-[3px] text-[11px] font-bold whitespace-nowrap text-ember-text"
            >
                Market Street
            </span>
            <div
                aria-hidden="true"
                className="absolute top-[40.9%] left-[48%] flex -translate-x-1/2 -translate-y-full flex-col items-center"
            >
                <span className="mb-1 rounded-full bg-ember-charcoal px-3 py-1.5 text-xs font-bold whitespace-nowrap text-ember-cream">
                    Ember House
                </span>
                <span className="flex size-[46px] items-center justify-center rounded-full border-4 border-white bg-ember-flame shadow-[0_0_0_8px_rgba(232,93,42,0.25)]">
                    <AppLogoIcon className="size-5" />
                </span>
            </div>
        </div>
    );
}
