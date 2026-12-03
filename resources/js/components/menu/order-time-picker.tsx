import { ChevronDown, Clock } from 'lucide-react';
import { useState } from 'react';
import type { Ordering, OrderTime } from '@/lib/menu';
import { useCart } from '@/lib/cart';
import { asapBlocked, dayLabel, formatMinutes, slotsFor } from '@/lib/menu';
import { cn } from '@/lib/utils';

type Props = {
    ordering: Ordering;
    value: OrderTime;
    onChange: (time: OrderTime) => void;
    label: string;
    hint: string;
};

const chip = (on: boolean) =>
    cn(
        'min-h-11 shrink-0 cursor-pointer rounded-full border-[1.5px] px-3.5 text-sm font-bold whitespace-nowrap',
        on
            ? 'border-ember-charcoal bg-ember-charcoal text-ember-cream'
            : 'border-[#DCCFBD] bg-white text-ember-charcoal',
    );

export function OrderTimePicker({
    ordering,
    value,
    onChange,
    label,
    hint,
}: Props) {
    const { mode } = useCart();
    const [open, setOpen] = useState(false);
    const closedNote = asapBlocked(ordering);
    const days = Array.from(
        { length: ordering.scheduleDays },
        (_, i) => i,
    ).filter((d) => slotsFor(ordering, d, mode).length > 0);
    const [day, setDay] = useState(value?.dayOffset ?? days[0] ?? 0);
    const slots = slotsFor(ordering, day, mode);
    const [minutes, setMinutes] = useState<number>(
        value?.minutes ?? slots[0] ?? 0,
    );
    const pickedMinutes = slots.includes(minutes) ? minutes : slots[0];

    return (
        <div>
            <div className="flex flex-wrap items-center gap-3">
                <button
                    type="button"
                    onClick={() => setOpen(!open)}
                    aria-expanded={open}
                    className="flex min-h-12 cursor-pointer items-center gap-2.5 rounded-full border-[1.5px] border-ember-charcoal bg-white px-[18px] text-[15px]"
                >
                    <Clock
                        className="size-[18px] text-ember-link"
                        strokeWidth={2.2}
                        aria-hidden="true"
                    />
                    <span>
                        Ordering for: <strong>{label}</strong>
                    </span>
                    <ChevronDown
                        className={cn(
                            'size-4 transition-transform',
                            open && 'rotate-180',
                        )}
                        strokeWidth={2.4}
                        aria-hidden="true"
                    />
                </button>
                <span className="text-[13px] text-ember-text">{hint}</span>
            </div>

            {open && (
                <div
                    role="group"
                    aria-label="Choose when you want your food"
                    className="mt-3 flex flex-col gap-3.5 rounded-[20px] border border-ember-line bg-white p-5"
                >
                    <span className="text-base font-bold">
                        When do you want your food?
                    </span>
                    {closedNote ? (
                        <p className="rounded-[14px] bg-[#FBEBD0] px-3.5 py-3 text-sm text-[#4A3A1E]">
                            {closedNote}
                        </p>
                    ) : (
                        <button
                            type="button"
                            aria-pressed={value === null}
                            onClick={() => {
                                onChange(null);
                                setOpen(false);
                            }}
                            className={cn('self-start', chip(value === null))}
                        >
                            As soon as possible
                        </button>
                    )}

                    {days.length > 0 && (
                        <div className="flex flex-col gap-2">
                            <span className="text-sm font-medium">
                                {closedNote
                                    ? 'Schedule ahead'
                                    : 'Or schedule ahead'}
                            </span>
                            <div
                                role="group"
                                aria-label="Day"
                                className="flex [scrollbar-width:none] gap-2 overflow-x-auto pb-1"
                            >
                                {days.map((d) => (
                                    <button
                                        key={d}
                                        type="button"
                                        aria-pressed={day === d}
                                        onClick={() => setDay(d)}
                                        className={chip(day === d)}
                                    >
                                        {dayLabel(ordering.today, d)}
                                    </button>
                                ))}
                            </div>
                            <div className="flex flex-wrap items-end gap-2">
                                <label className="flex min-w-40 flex-1 flex-col gap-1.5 text-sm font-medium">
                                    Time
                                    <select
                                        value={pickedMinutes}
                                        onChange={(e) =>
                                            setMinutes(
                                                parseInt(e.target.value, 10),
                                            )
                                        }
                                        className="h-12 rounded-xl border-[1.5px] border-[#D9CCB9] bg-white px-3 text-base"
                                    >
                                        {slots.map((m) => (
                                            <option key={m} value={m}>
                                                {formatMinutes(m)} –{' '}
                                                {formatMinutes(
                                                    m + ordering.slots[mode],
                                                )}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <button
                                    type="button"
                                    onClick={() => {
                                        onChange({
                                            dayOffset: day,
                                            minutes: pickedMinutes,
                                        });
                                        setOpen(false);
                                    }}
                                    className="h-12 cursor-pointer rounded-full bg-ember-flame px-5 text-[15px] font-bold text-ember-charcoal"
                                >
                                    Schedule for {dayLabel(ordering.today, day)}
                                    , {formatMinutes(pickedMinutes)}
                                </button>
                            </div>
                        </div>
                    )}

                    <span className="text-[13px] text-ember-caption">
                        Some dishes are lunch-only or dinner-only. The menu
                        updates to show what’s available at your time.
                    </span>
                </div>
            )}
        </div>
    );
}
