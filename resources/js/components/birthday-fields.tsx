export type BirthdayPart = number | '';

type Value = BirthdayPart;

const MONTHS = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
];

/** Optional birthday, month and day only. Works inside a plain form or controlled. */
export function BirthdayFields({
    className,
    error,
    month,
    day,
    onChange,
}: {
    className: string;
    error?: string;
    month?: Value;
    day?: Value;
    onChange?: (month: Value, day: Value) => void;
}) {
    const toValue = (v: string): Value => (v === '' ? '' : Number(v));
    const controlled = onChange !== undefined;

    return (
        <fieldset className="flex flex-col gap-1.5">
            <legend className="mb-1.5 text-sm font-medium">
                Birthday{' '}
                <span className="font-normal text-ember-caption">
                    (optional, for your birthday treat)
                </span>
            </legend>
            <div className="grid grid-cols-2 gap-3">
                <select
                    name="birth_month"
                    aria-label="Birthday month"
                    aria-invalid={!!error}
                    className={className}
                    {...(controlled
                        ? {
                              value: month,
                              onChange: (e) =>
                                  onChange(toValue(e.target.value), day ?? ''),
                          }
                        : { defaultValue: '' })}
                >
                    <option value="">Month</option>
                    {MONTHS.map((m, i) => (
                        <option key={m} value={i + 1}>
                            {m}
                        </option>
                    ))}
                </select>
                <select
                    name="birth_day"
                    aria-label="Birthday day"
                    aria-invalid={!!error}
                    className={className}
                    {...(controlled
                        ? {
                              value: day,
                              onChange: (e) =>
                                  onChange(
                                      month ?? '',
                                      toValue(e.target.value),
                                  ),
                          }
                        : { defaultValue: '' })}
                >
                    <option value="">Day</option>
                    {Array.from({ length: 31 }, (_, i) => (
                        <option key={i} value={i + 1}>
                            {i + 1}
                        </option>
                    ))}
                </select>
            </div>
            {error && (
                <span role="alert" className="text-[13px] text-ember-danger">
                    {error}
                </span>
            )}
        </fieldset>
    );
}
