import { Head, Link } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import { contact, home, policies } from '@/routes';

type Dish = {
    name: string;
    category: string;
    allergens: string[] | null;
    note: string | null;
};

type Props = {
    current: string;
    documents: Record<string, { title: string; short: string }>;
    policy: {
        title: string;
        intro: string;
        sections: { id: string; title: string; paragraphs: string[] }[];
    };
    updated: string;
    isDraft: boolean;
    phone: string;
    allergens: Record<string, string>;
    dishes: Dish[];
};

export default function Policies({
    current,
    documents,
    policy,
    updated,
    isDraft,
    phone,
    allergens,
    dishes,
}: Props) {
    return (
        <>
            <Head title={policy.title} />

            <section className="bg-ember-charcoal text-ember-cream">
                <div className="mx-auto flex max-w-[1240px] flex-col gap-2.5 px-5 pt-10 pb-12 md:px-8">
                    <nav
                        aria-label="Breadcrumb"
                        className="text-sm text-[#CFC4B4]"
                    >
                        <Link href={home()} className="underline">
                            Home
                        </Link>{' '}
                        <span aria-hidden="true">/</span>{' '}
                        <span className="text-ember-gold">Policies</span>
                    </nav>
                    <span className="font-display text-[34px] font-semibold md:text-[40px]">
                        Policies and guides
                    </span>
                    <span className="text-[#CFC4B4]">
                        Plain-language answers on privacy, terms, refunds and
                        allergens.
                    </span>
                </div>
            </section>

            <main
                id="main"
                className="mx-auto flex max-w-[1240px] flex-col gap-8 px-5 pt-8 pb-[104px] md:px-8 lg:flex-row lg:items-start lg:gap-10 lg:pt-10"
            >
                <aside className="flex min-w-0 flex-col gap-[18px] lg:sticky lg:top-6 lg:w-[300px] lg:shrink-0">
                    <nav
                        aria-label="Policies"
                        className="flex gap-2 overflow-x-auto pb-1 lg:flex-col lg:gap-1 lg:rounded-[20px] lg:border lg:border-ember-line lg:bg-white lg:p-2"
                    >
                        {Object.entries(documents).map(([key, d]) => (
                            <Link
                                key={key}
                                href={policies(key)}
                                aria-current={
                                    current === key ? 'page' : undefined
                                }
                                className={cn(
                                    'flex min-h-[42px] shrink-0 items-center rounded-full border px-4 text-sm font-bold whitespace-nowrap lg:min-h-12 lg:rounded-[14px] lg:border-0 lg:text-[15px]',
                                    current === key
                                        ? 'border-ember-charcoal bg-ember-charcoal text-ember-cream'
                                        : 'border-[#DCCFBD] bg-white lg:font-medium lg:hover:bg-ember-cream',
                                )}
                            >
                                <span className="lg:hidden">{d.short}</span>
                                <span className="hidden lg:inline">
                                    {d.title}
                                </span>
                            </Link>
                        ))}
                    </nav>
                    <nav
                        aria-label="On this page"
                        className="hidden flex-col gap-2 px-3 text-sm lg:flex"
                    >
                        <span className="text-xs font-bold tracking-[1.5px] text-ember-caption uppercase">
                            On this page
                        </span>
                        {policy.sections.map((s) => (
                            <a
                                key={s.id}
                                href={`#${s.id}`}
                                className="flex min-h-7 items-center text-ember-link underline"
                            >
                                {s.title}
                            </a>
                        ))}
                    </nav>
                </aside>

                <article className="flex max-w-[820px] min-w-0 flex-1 flex-col gap-[22px]">
                    {isDraft && (
                        <div
                            role="note"
                            className="flex items-start gap-3 rounded-2xl bg-[#FBEBD0] px-4 py-3.5 text-sm text-[#4A3A1E]"
                        >
                            <CircleAlert
                                className="mt-px size-5 shrink-0 text-[#7A4B06]"
                                aria-hidden="true"
                            />
                            <span>
                                <strong>Template text.</strong> This is a
                                starting draft. Have it reviewed by a lawyer,
                                and check the allergen guide with your chef,
                                before opening to customers.
                            </span>
                        </div>
                    )}
                    <header className="flex flex-col gap-2.5">
                        <h1 className="font-display text-[36px] leading-[1.05] font-semibold md:text-5xl">
                            {policy.title}
                        </h1>
                        <span className="text-sm text-ember-caption">
                            {current === 'allergens'
                                ? 'Dish details come straight from our menu.'
                                : `Last updated ${updated}`}
                        </span>
                        <p className="text-lg leading-relaxed text-[#3E362E]">
                            {policy.intro}
                        </p>
                    </header>

                    {current === 'allergens' && (
                        <AllergenChecker
                            allergens={allergens}
                            dishes={dishes}
                            phone={phone}
                            isDraft={isDraft}
                        />
                    )}

                    {policy.sections.map((s, i) => (
                        <section
                            key={s.id}
                            id={s.id}
                            className="flex scroll-mt-6 flex-col gap-2.5 pt-1.5"
                        >
                            <h2 className="flex gap-2.5 font-display text-2xl leading-tight font-semibold">
                                <span className="text-ember-link">
                                    {i + 1}.
                                </span>
                                {s.title}
                            </h2>
                            {s.paragraphs.map((p) => (
                                <p
                                    key={p}
                                    className="leading-[1.7] [overflow-wrap:anywhere] text-[#3E362E]"
                                >
                                    {p}
                                </p>
                            ))}
                        </section>
                    ))}

                    <div className="mt-2 flex flex-wrap items-center justify-between gap-3.5 rounded-[20px] bg-ember-charcoal p-5 text-ember-cream">
                        <div className="flex flex-col gap-1">
                            <span className="font-bold">
                                Still have a question?
                            </span>
                            <span className="text-sm text-[#CFC4B4]">
                                Our team replies within 1 business day.
                            </span>
                        </div>
                        <Link
                            href={contact()}
                            className="flex h-12 items-center rounded-full bg-ember-flame px-[22px] font-bold text-ember-charcoal"
                        >
                            Contact us
                        </Link>
                    </div>
                </article>
            </main>
        </>
    );
}

function AllergenChecker({
    allergens,
    dishes,
    phone,
    isDraft,
}: Pick<Props, 'allergens' | 'dishes' | 'phone' | 'isDraft'>) {
    const [avoid, setAvoid] = useState<string[]>([]);
    const names = (keys: string[]) =>
        keys.map((k) => allergens[k].toLowerCase()).join(', ');
    const notListed = dishes.filter(
        (d) => d.allergens && !d.allergens.some((a) => avoid.includes(a)),
    ).length;

    return (
        <section
            aria-label="Allergen checker"
            className="flex flex-col gap-3.5 rounded-3xl border border-ember-line bg-white p-5 md:p-6"
        >
            <div className="flex min-h-10 items-center justify-between gap-2.5">
                <h2 className="text-lg font-bold">I avoid…</h2>
                {avoid.length > 0 && (
                    <button
                        type="button"
                        onClick={() => setAvoid([])}
                        className="min-h-10 cursor-pointer font-bold text-ember-link"
                    >
                        Clear
                    </button>
                )}
            </div>
            <div
                role="group"
                aria-label="Allergens to avoid"
                className="flex flex-wrap gap-2"
            >
                {Object.entries(allergens).map(([key, label]) => {
                    const on = avoid.includes(key);

                    return (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={on}
                            onClick={() =>
                                setAvoid(
                                    on
                                        ? avoid.filter((a) => a !== key)
                                        : [...avoid, key],
                                )
                            }
                            className={cn(
                                'min-h-[42px] cursor-pointer rounded-full border-[1.5px] px-3.5 text-sm font-bold',
                                on
                                    ? 'border-ember-danger bg-ember-danger text-white'
                                    : 'border-[#DCCFBD] bg-white',
                            )}
                        >
                            {label}
                        </button>
                    );
                })}
            </div>
            <p aria-live="polite" className="text-sm font-bold">
                {avoid.length > 0
                    ? `${notListed} of ${dishes.length} dishes don’t list ${names(avoid)} as an ingredient. They may still contain traces.`
                    : 'Pick allergens above to check each dish.'}
            </p>

            <ul className="flex flex-col rounded-2xl border border-ember-line">
                {dishes.map((d) => {
                    const hits = (d.allergens ?? []).filter((a) =>
                        avoid.includes(a),
                    );

                    return (
                        <li
                            key={d.name}
                            className="flex flex-col gap-2 border-b border-[#F0E6D8] px-4 py-3 text-sm last:border-b-0"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="font-bold">
                                    {d.name}
                                    <span className="block text-xs font-medium text-ember-caption">
                                        {d.category}
                                    </span>
                                </span>
                                {avoid.length > 0 && (
                                    <Status
                                        tone={
                                            !d.allergens
                                                ? 'unknown'
                                                : hits.length > 0
                                                  ? 'contains'
                                                  : // Not checked by the chef yet, so no green label.
                                                    isDraft
                                                    ? 'unknown'
                                                    : 'clear'
                                        }
                                        text={
                                            !d.allergens
                                                ? 'Ask us first'
                                                : hits.length > 0
                                                  ? `Contains ${names(hits)}`
                                                  : isDraft
                                                    ? 'Not listed · ask us first'
                                                    : 'Not an ingredient'
                                        }
                                    />
                                )}
                            </div>
                            <span className="flex flex-wrap gap-1.5">
                                {d.allergens?.map((a) => (
                                    <span
                                        key={a}
                                        className={cn(
                                            'rounded-full px-2.5 py-1 text-xs font-bold',
                                            avoid.includes(a)
                                                ? 'bg-ember-danger text-white'
                                                : 'bg-ember-sand text-ember-text',
                                        )}
                                    >
                                        {allergens[a]}
                                    </span>
                                ))}
                                {d.allergens?.length === 0 && (
                                    <span className="text-xs text-ember-text">
                                        None of these as an ingredient
                                    </span>
                                )}
                                {!d.allergens && (
                                    <span className="text-xs text-ember-text">
                                        Not recorded yet. Call {phone}.
                                    </span>
                                )}
                            </span>
                            {d.note && (
                                <span className="text-[13px] text-ember-text">
                                    {d.note}
                                </span>
                            )}
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}

function Status({
    tone,
    text,
}: {
    tone: 'contains' | 'clear' | 'unknown';
    text: string;
}) {
    return (
        <span
            className={cn(
                'rounded-full px-2.5 py-1 text-xs font-bold',
                tone === 'contains' && 'bg-[#FBE3D6] text-[#7A1F15]',
                tone === 'clear' && 'bg-[#E3F0D8] text-ember-success',
                tone === 'unknown' && 'bg-[#FBEBD0] text-[#7A4B06]',
            )}
        >
            {text}
        </span>
    );
}
