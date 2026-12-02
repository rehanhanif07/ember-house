import { Link } from '@inertiajs/react';
import { useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Shared pieces for the Ember House sign-in and account forms. */

export function fieldClass(invalid = false): string {
    return cn(
        'h-12 w-full rounded-[14px] border-[1.5px] bg-white px-4 text-base text-ember-charcoal outline-none focus-visible:ring-2 focus-visible:ring-ember-flame focus-visible:ring-offset-1',
        invalid ? 'border-ember-danger' : 'border-[#D9CCB9]',
    );
}

export function Field({
    label,
    htmlFor,
    error,
    hint,
    aside,
    children,
}: {
    label: string;
    htmlFor: string;
    error?: string;
    hint?: string;
    aside?: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-1.5">
            <div className="flex items-center justify-between gap-2">
                <label htmlFor={htmlFor} className="text-sm font-medium">
                    {label}
                </label>
                {aside}
            </div>
            {children}
            {hint && !error && (
                <span className="text-xs text-ember-caption">{hint}</span>
            )}
            {error && (
                <span
                    id={`${htmlFor}-error`}
                    className="text-[13px] text-ember-danger"
                >
                    {error}
                </span>
            )}
        </div>
    );
}

/** Password box with a Show / Hide button inside it, as in the design. */
export function PasswordField({
    invalid,
    className,
    ...props
}: Omit<ComponentProps<'input'>, 'type'> & { invalid?: boolean }) {
    const [shown, setShown] = useState(false);

    return (
        <div className="relative">
            <input
                {...props}
                type={shown ? 'text' : 'password'}
                aria-invalid={invalid}
                className={cn(fieldClass(invalid), 'pr-[84px]', className)}
            />
            <button
                type="button"
                onClick={() => setShown(!shown)}
                aria-label={shown ? 'Hide password' : 'Show password'}
                className="absolute top-1/2 right-1.5 h-[38px] -translate-y-1/2 cursor-pointer rounded-[10px] bg-ember-cream px-3.5 text-[13px] font-bold"
            >
                {shown ? 'Hide' : 'Show'}
            </button>
        </div>
    );
}

const LEVELS = [
    { label: 'Too short', color: '#A3261B', width: 15 },
    { label: 'Weak', color: '#A3261B', width: 30 },
    { label: 'Okay', color: '#B8431A', width: 55 },
    { label: 'Good', color: '#2F5214', width: 80 },
    { label: 'Strong', color: '#2F5214', width: 100 },
];

/** A rough guide only; the server's password rules decide. */
export function PasswordStrength({ password }: { password: string }) {
    if (!password) {
        return null;
    }

    const variety = [/[a-z]/, /[A-Z]/, /\d/, /[^A-Za-z0-9]/].filter((re) =>
        re.test(password),
    ).length;
    const index =
        password.length < 8
            ? 0
            : Math.min(4, variety + (password.length >= 12 ? 1 : 0));
    const level = LEVELS[index];

    return (
        <div className="flex items-center gap-2.5" aria-live="polite">
            <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-ember-sand">
                <div
                    className="h-full rounded-full transition-[width]"
                    style={{
                        width: `${level.width}%`,
                        background: level.color,
                    }}
                />
            </div>
            <span className="text-xs font-bold" style={{ color: level.color }}>
                {level.label}
            </span>
        </div>
    );
}

/** Sign in / Create account switch at the top of both forms. */
export function AuthTabs({
    current,
    signInHref,
    registerHref,
}: {
    current: 'signin' | 'register';
    signInHref: string;
    registerHref: string;
}) {
    const tab = (on: boolean) =>
        cn(
            'flex h-11 flex-1 items-center justify-center rounded-full text-[15px] font-bold',
            on
                ? 'bg-ember-charcoal text-ember-cream'
                : 'text-ember-text hover:text-ember-charcoal',
        );

    return (
        <nav
            aria-label="Sign in or create account"
            className="flex rounded-full bg-ember-sand p-1"
        >
            {current === 'signin' ? (
                <span aria-current="page" className={tab(true)}>
                    Sign in
                </span>
            ) : (
                <Link href={signInHref} className={tab(false)}>
                    Sign in
                </Link>
            )}
            {current === 'register' ? (
                <span aria-current="page" className={tab(true)}>
                    Create account
                </span>
            ) : (
                <Link href={registerHref} className={tab(false)}>
                    Create account
                </Link>
            )}
        </nav>
    );
}

export function Checkbox({
    name,
    defaultChecked,
    children,
    invalid,
}: {
    name: string;
    defaultChecked?: boolean;
    children: ReactNode;
    invalid?: boolean;
}) {
    return (
        <label className="flex min-h-8 cursor-pointer items-start gap-2.5 text-sm leading-[1.45]">
            <input
                type="checkbox"
                name={name}
                value="1"
                defaultChecked={defaultChecked}
                aria-invalid={invalid}
                className="mt-0.5 size-5 shrink-0 accent-ember-flame"
            />
            <span>{children}</span>
        </label>
    );
}

export function SubmitButton({
    processing,
    children,
    processingLabel,
}: {
    processing: boolean;
    children: ReactNode;
    processingLabel: string;
}) {
    return (
        <button
            type="submit"
            disabled={processing}
            className="h-[52px] cursor-pointer rounded-full bg-ember-flame text-base font-bold text-ember-charcoal disabled:cursor-not-allowed disabled:opacity-60"
        >
            {processing ? processingLabel : children}
        </button>
    );
}
