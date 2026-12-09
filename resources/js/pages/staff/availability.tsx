import { router, usePage } from '@inertiajs/react';
import { Minus, Plus } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useLiveReload } from '@/hooks/use-live-reload';
import { StaffShell } from '@/components/staff/staff-shell';
import type { StaffToday } from '@/components/staff/staff-shell';
import { formatMinutes } from '@/lib/menu';
import { cn } from '@/lib/utils';
import { dish, online, rider, slot } from '@/routes/staff/availability';

type Rider = {
    id: number;
    name: string;
    phone: string | null;
    onShift: boolean;
    out: string | null;
    /** Deliveries finished today. */
    today: number;
};
type Slot = {
    minutes: number;
    limit: number;
    booked: number;
    paused: boolean;
    open: boolean;
};

type Props = {
    today: StaffToday;
    canManageOrders: boolean;
    extraChoices: number[];
    menu: {
        name: string;
        dishes: { id: number; name: string; available: boolean }[];
    }[];
    riders: Rider[];
    slots: Slot[];
    windowMinutes: number;
};

const STATUSES = [
    { value: 'open', label: 'Open', sub: 'Taking orders normally' },
    { value: 'busy', label: 'Busy', sub: 'Adds 15 min to quotes' },
    { value: 'paused', label: 'Paused', sub: 'No new online orders' },
];

const MAX_LIMIT = 20;

export default function Availability({
    today,
    canManageOrders,
    extraChoices,
    menu,
    riders,
    slots,
    windowMinutes,
}: Props) {
    useLiveReload('orders', ['today', 'menu', 'riders', 'slots'], {
        fallbackMs: 15000,
        // Sold-out dishes and shifts aren't announced, so this keeps checking for them.
        connectedMs: 15000,
    });

    const { errors } = usePage().props as { errors: Record<string, string> };
    const [busy, setBusy] = useState(false);
    const error = Object.values(errors)[0];
    const soldOut = menu
        .flatMap((c) => c.dishes)
        .filter((d) => !d.available).length;
    const extra = today.online.extraMinutes;

    const post = (
        url: string,
        data: Record<string, string | number | boolean>,
    ) => {
        setBusy(true);
        router.post(url, data, {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => setBusy(false),
        });
    };

    const dishes = (
        <Card
            title="Dishes"
            aside={`${soldOut} sold out today`}
            hint="Customers see sold-out dishes marked “Sold out today” and can’t order them until you switch them back on."
        >
            {menu.map((category) => (
                <div key={category.name} className="flex flex-col">
                    <h3 className="mt-2.5 text-xs font-bold tracking-[1.5px] text-[#8F3212] uppercase">
                        {category.name}
                    </h3>
                    {category.dishes.map((d) => (
                        <div
                            key={d.id}
                            className="flex min-h-[52px] items-center gap-3 border-b border-[#F0E6D8]"
                        >
                            <span className="flex-1 text-[15px] font-medium">
                                {d.name}
                            </span>
                            <State good={d.available}>
                                {d.available ? 'Available' : 'Sold out'}
                            </State>
                            <Switch
                                on={d.available}
                                disabled={busy}
                                label={`${d.name} available`}
                                onToggle={() =>
                                    post(dish.url(d.id), {
                                        available: !d.available,
                                    })
                                }
                            />
                        </div>
                    ))}
                </div>
            ))}
        </Card>
    );

    return (
        <>
            <StaffShell
                current="availability"
                title="Menu & time slots"
                today={today}
                canManageOrders={canManageOrders}
            >
                {error && (
                    <p
                        role="alert"
                        className="shrink-0 bg-ember-danger px-6 py-2.5 text-sm font-bold text-white"
                    >
                        {error}
                    </p>
                )}
                {!canManageOrders ? (
                    <div className="min-h-0 flex-1 overflow-y-auto p-[18px]">
                        {dishes}
                    </div>
                ) : (
                    <div className="grid min-h-0 flex-1 gap-4 overflow-y-auto p-[18px] xl:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] xl:overflow-hidden">
                        <div className="flex min-h-0 [scrollbar-width:thin] flex-col gap-4 xl:overflow-y-auto xl:pr-1 [&>*]:shrink-0">
                            <Card title="Online ordering">
                                <div
                                    role="radiogroup"
                                    aria-label="Online ordering status"
                                    className="flex gap-2"
                                >
                                    {STATUSES.map((s) => (
                                        <Segment
                                            key={s.value}
                                            role="radio"
                                            on={today.online.status === s.value}
                                            disabled={busy}
                                            onClick={() =>
                                                post(online.url(), {
                                                    status: s.value,
                                                })
                                            }
                                        >
                                            {s.label}
                                            <span className="text-[11px] font-medium">
                                                {s.sub}
                                            </span>
                                        </Segment>
                                    ))}
                                </div>
                                <span className="mt-2 text-sm font-medium">
                                    Extra prep time on new orders
                                </span>
                                <div
                                    role="group"
                                    aria-label="Extra prep time"
                                    className="flex gap-2"
                                >
                                    {extraChoices.map((m) => (
                                        <Segment
                                            key={m}
                                            on={extra === m}
                                            disabled={busy}
                                            onClick={() =>
                                                post(online.url(), {
                                                    extra_minutes: m,
                                                })
                                            }
                                        >
                                            {m === 0 ? 'Normal' : `+${m} min`}
                                        </Segment>
                                    ))}
                                </div>
                                <span className="text-[13px] text-ember-caption">
                                    {extra
                                        ? `Customers see times ${extra} min longer.`
                                        : 'Quoted times are normal.'}
                                </span>
                            </Card>

                            <Card
                                title="Riders on shift"
                                aside={`${riders.filter((r) => r.onShift).length} of ${riders.length} on shift`}
                                hint="Switch riders on when they arrive. Only riders on shift appear when you assign a delivery. Add new riders in the admin under Team & roles."
                            >
                                {riders.length === 0 && (
                                    <p className="text-sm text-ember-text">
                                        No riders yet. Give a team member the
                                        Rider role to see them here.
                                    </p>
                                )}
                                {riders.map((r) => (
                                    <div
                                        key={r.id}
                                        className="flex min-h-[60px] items-center gap-3 border-b border-[#F0E6D8]"
                                    >
                                        <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                                            <strong className="text-[15px]">
                                                {r.name}
                                            </strong>
                                            <span className="text-[13px] text-ember-caption">
                                                {[
                                                    r.phone ??
                                                        'No phone number saved',
                                                    `${r.today} ${r.today === 1 ? 'delivery' : 'deliveries'} today`,
                                                ].join(' · ')}
                                            </span>
                                        </span>
                                        <State
                                            tone={
                                                r.out
                                                    ? 'busy'
                                                    : r.onShift
                                                      ? 'good'
                                                      : 'off'
                                            }
                                        >
                                            {r.out
                                                ? `On delivery ${r.out}`
                                                : r.onShift
                                                  ? 'On shift'
                                                  : 'Off shift'}
                                        </State>
                                        <Switch
                                            on={r.onShift}
                                            disabled={
                                                busy ||
                                                (r.onShift && r.out !== null)
                                            }
                                            label={`${r.name} on shift`}
                                            onToggle={() =>
                                                post(rider.url(r.id), {
                                                    on_shift: !r.onShift,
                                                })
                                            }
                                        />
                                    </div>
                                ))}
                            </Card>

                            {dishes}
                        </div>

                        <div className="min-h-0 [scrollbar-width:thin] xl:overflow-y-auto">
                            <Card
                                title="Today’s time slots"
                                hint="Set how many scheduled orders each slot takes, or pause one when the kitchen is slammed. ASAP orders don’t count."
                            >
                                {slots.length === 0 && (
                                    <p className="text-sm text-ember-text">
                                        No slots left today.
                                    </p>
                                )}
                                {slots.map((s) => {
                                    const name = `${formatMinutes(s.minutes)} – ${formatMinutes(s.minutes + windowMinutes)}`;

                                    return (
                                        <div
                                            key={s.minutes}
                                            className="flex flex-col gap-2 border-b border-[#F0E6D8] py-3"
                                        >
                                            <div className="flex items-center gap-3">
                                                <span className="flex-1 text-[15px] font-bold">
                                                    {name}
                                                </span>
                                                <State good={s.open}>
                                                    {s.paused
                                                        ? 'Paused'
                                                        : s.open
                                                          ? 'Open'
                                                          : 'Full'}
                                                </State>
                                                <Switch
                                                    on={!s.paused}
                                                    disabled={busy}
                                                    label={`${name} slot open`}
                                                    onToggle={() =>
                                                        post(slot.url(), {
                                                            minutes: s.minutes,
                                                            paused: !s.paused,
                                                        })
                                                    }
                                                />
                                            </div>
                                            <div className="flex items-center gap-3">
                                                <div className="h-2 flex-1 overflow-hidden rounded-full bg-ember-sand">
                                                    <div
                                                        className={cn(
                                                            'h-full rounded-full',
                                                            s.booked >= s.limit
                                                                ? 'bg-ember-danger'
                                                                : 'bg-ember-flame',
                                                        )}
                                                        style={{
                                                            width: `${Math.min(100, (s.booked / s.limit) * 100)}%`,
                                                        }}
                                                    />
                                                </div>
                                                <span className="min-w-[92px] text-[13px] text-ember-text">
                                                    {s.booked} / {s.limit}{' '}
                                                    orders
                                                </span>
                                                <span
                                                    role="group"
                                                    aria-label={`Order limit for ${name}`}
                                                    className="flex items-center gap-1 rounded-full border border-[#DCCFBD] p-0.5"
                                                >
                                                    <button
                                                        type="button"
                                                        aria-label="Lower limit"
                                                        disabled={
                                                            busy || s.limit <= 1
                                                        }
                                                        onClick={() =>
                                                            post(slot.url(), {
                                                                minutes:
                                                                    s.minutes,
                                                                limit:
                                                                    s.limit - 1,
                                                            })
                                                        }
                                                        className="flex size-9 cursor-pointer items-center justify-center rounded-full bg-ember-cream disabled:opacity-50"
                                                    >
                                                        <Minus
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                    </button>
                                                    <span className="min-w-6 text-center font-bold">
                                                        {s.limit}
                                                    </span>
                                                    <button
                                                        type="button"
                                                        aria-label="Raise limit"
                                                        disabled={
                                                            busy ||
                                                            s.limit >= MAX_LIMIT
                                                        }
                                                        onClick={() =>
                                                            post(slot.url(), {
                                                                minutes:
                                                                    s.minutes,
                                                                limit:
                                                                    s.limit + 1,
                                                            })
                                                        }
                                                        className="flex size-9 cursor-pointer items-center justify-center rounded-full bg-ember-charcoal text-ember-cream disabled:opacity-50"
                                                    >
                                                        <Plus
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                    </button>
                                                </span>
                                            </div>
                                        </div>
                                    );
                                })}
                            </Card>
                        </div>
                    </div>
                )}
            </StaffShell>
        </>
    );
}

function Card({
    title,
    aside,
    hint,
    children,
}: {
    title: string;
    aside?: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <section
            aria-label={title}
            className="flex flex-col gap-2 rounded-[18px] border border-ember-line bg-white p-[18px]"
        >
            <div className="flex items-baseline justify-between gap-3">
                <h2 className="font-sans text-lg font-bold">{title}</h2>
                {aside && (
                    <span className="text-[13px] text-ember-caption">
                        {aside}
                    </span>
                )}
            </div>
            {hint && (
                <span className="text-[13px] text-ember-caption">{hint}</span>
            )}
            {children}
        </section>
    );
}

/** Green: fine. Brown: busy or sold out. Grey: switched off. */
function State({
    good,
    tone,
    children,
}: {
    good?: boolean;
    tone?: 'good' | 'busy' | 'off';
    children: ReactNode;
}) {
    const shade = tone ?? (good ? 'good' : 'busy');

    return (
        <span
            className={cn(
                'text-[13px] font-bold whitespace-nowrap',
                {
                    good: 'text-ember-success',
                    busy: 'text-[#8F3212]',
                    off: 'text-ember-caption',
                }[shade],
            )}
        >
            {children}
        </span>
    );
}

function Segment({
    on,
    role,
    disabled,
    onClick,
    children,
}: {
    on: boolean;
    role?: 'radio';
    disabled: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            role={role}
            aria-checked={role ? on : undefined}
            aria-pressed={role ? undefined : on}
            disabled={disabled}
            onClick={onClick}
            className={cn(
                'flex min-h-[52px] flex-1 cursor-pointer flex-col items-center justify-center gap-0.5 rounded-xl border-[1.5px] px-1 text-[15px] font-bold',
                on
                    ? 'border-ember-charcoal bg-ember-charcoal text-ember-cream'
                    : 'border-[#DCCFBD] bg-white',
            )}
        >
            {children}
        </button>
    );
}

function Switch({
    on,
    label,
    disabled,
    onToggle,
}: {
    on: boolean;
    label: string;
    disabled: boolean;
    onToggle: () => void;
}) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={on}
            aria-label={label}
            disabled={disabled}
            onClick={onToggle}
            className={cn(
                'relative h-[30px] w-[52px] shrink-0 cursor-pointer rounded-full transition-colors disabled:cursor-not-allowed disabled:opacity-50',
                on ? 'bg-ember-success' : 'bg-[#CDBFAB]',
            )}
        >
            <span
                className={cn(
                    'absolute top-[3px] size-6 rounded-full bg-white transition-[left]',
                    on ? 'left-[25px]' : 'left-[3px]',
                )}
            />
        </button>
    );
}
