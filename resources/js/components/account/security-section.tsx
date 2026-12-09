import { Form, Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import {
    Field,
    PasswordField,
    PasswordStrength,
} from '@/components/auth/auth-fields';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import { security as unlockSecurity } from '@/routes/account';
import { destroy as deleteAccount } from '@/routes/profile';
import { disable, enable } from '@/routes/two-factor';
import { update as updatePassword } from '@/routes/user-password';

export type Security = {
    passwordRules: string;
    passwordSaved: boolean;
    twoFactor: boolean;
    twoFactorEnabled: boolean;
    requiresConfirmation: boolean;
    /** The password was typed in the last few hours, so two-factor can be changed. */
    unlocked: boolean;
};

const card =
    'flex flex-col gap-3.5 rounded-[22px] border border-ember-line bg-white p-[22px]';
const primary =
    'h-12 cursor-pointer self-start rounded-full bg-ember-flame px-6 font-bold text-ember-charcoal disabled:cursor-not-allowed disabled:opacity-60';
const outline =
    'flex h-11 cursor-pointer items-center gap-2 self-start rounded-full border-[1.5px] border-ember-charcoal px-5 text-sm font-bold disabled:opacity-60';

/** Account → Profile and settings: password, two-factor sign-in. */
export function SecuritySection({ security }: { security: Security }) {
    return (
        <>
            <ChangePassword security={security} />
            {security.twoFactor && <TwoFactor security={security} />}
        </>
    );
}

function ChangePassword({ security }: { security: Security }) {
    const [password, setPassword] = useState('');
    const [saved, setSaved] = useState(security.passwordSaved);

    return (
        <section aria-labelledby="password-title" className={card}>
            <span id="password-title" className="text-[17px] font-bold">
                Password
            </span>
            <Form
                {...updatePassword.form()}
                options={{ preserveScroll: true }}
                resetOnError={[
                    'password',
                    'password_confirmation',
                    'current_password',
                ]}
                resetOnSuccess
                onSuccess={() => {
                    setSaved(true);
                    setPassword('');
                }}
                onStart={() => setSaved(false)}
                className="flex flex-col gap-3.5"
            >
                {({ errors, processing }) => (
                    <>
                        <Field
                            label="Current password"
                            htmlFor="current_password"
                            error={errors.current_password}
                        >
                            <PasswordField
                                id="current_password"
                                name="current_password"
                                autoComplete="current-password"
                                invalid={!!errors.current_password}
                            />
                        </Field>
                        <div className="grid gap-3.5 sm:grid-cols-2">
                            <Field
                                label="New password"
                                htmlFor="password"
                                error={errors.password}
                            >
                                <PasswordField
                                    id="password"
                                    name="password"
                                    autoComplete="new-password"
                                    placeholder="8 or more characters"
                                    passwordrules={security.passwordRules}
                                    value={password}
                                    onChange={(e) =>
                                        setPassword(e.target.value)
                                    }
                                    invalid={!!errors.password}
                                />
                                <PasswordStrength password={password} />
                            </Field>
                            <Field
                                label="Type it again"
                                htmlFor="password_confirmation"
                                error={errors.password_confirmation}
                            >
                                <PasswordField
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    autoComplete="new-password"
                                    passwordrules={security.passwordRules}
                                    invalid={!!errors.password_confirmation}
                                />
                            </Field>
                        </div>
                        <div className="flex flex-wrap items-center gap-3">
                            <button
                                type="submit"
                                disabled={processing}
                                className={primary}
                            >
                                {processing ? 'Saving…' : 'Change password'}
                            </button>
                            {saved && (
                                <span
                                    role="status"
                                    className="text-sm font-bold text-ember-success"
                                >
                                    Password changed
                                </span>
                            )}
                        </div>
                    </>
                )}
            </Form>
        </section>
    );
}

function TwoFactor({ security }: { security: Security }) {
    const {
        qrCodeSvg,
        hasSetupData,
        manualSetupKey,
        clearSetupData,
        clearTwoFactorAuthData,
        fetchSetupData,
        recoveryCodesList,
        fetchRecoveryCodes,
        errors,
    } = useTwoFactorAuth();
    const [showSetup, setShowSetup] = useState(false);
    const wasOn = useRef(security.twoFactorEnabled);

    useEffect(() => {
        if (wasOn.current && !security.twoFactorEnabled) {
            clearTwoFactorAuthData();
        }

        wasOn.current = security.twoFactorEnabled;
    }, [security.twoFactorEnabled, clearTwoFactorAuthData]);

    return (
        <section
            id="security"
            aria-labelledby="two-factor-title"
            className={card}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span id="two-factor-title" className="text-[17px] font-bold">
                    Two-factor sign-in
                </span>
                <span
                    className={
                        security.twoFactorEnabled
                            ? 'rounded-full bg-[#E3F0D8] px-[11px] py-[5px] text-xs font-bold text-ember-success'
                            : 'rounded-full bg-ember-sand px-[11px] py-[5px] text-xs font-bold text-ember-text'
                    }
                >
                    {security.twoFactorEnabled ? 'On' : 'Off'}
                </span>
            </div>
            <p className="text-sm text-ember-text">
                {security.twoFactorEnabled
                    ? 'When you sign in, you’ll also type a 6-digit code from the authenticator app on your phone.'
                    : 'Add a second step when you sign in: a 6-digit code from an authenticator app on your phone, like Google Authenticator or 1Password.'}
            </p>

            {!security.unlocked ? (
                <Link href={unlockSecurity()} className={outline}>
                    <ShieldCheck className="size-4" aria-hidden="true" />
                    {security.twoFactorEnabled
                        ? 'Manage two-factor sign-in'
                        : 'Set up two-factor sign-in'}
                </Link>
            ) : security.twoFactorEnabled ? (
                <>
                    <TwoFactorRecoveryCodes
                        recoveryCodesList={recoveryCodesList}
                        fetchRecoveryCodes={fetchRecoveryCodes}
                        errors={errors}
                    />
                    <Form
                        {...disable.form()}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <button
                                type="submit"
                                disabled={processing}
                                className="h-11 cursor-pointer text-sm font-bold text-[#8F3212] disabled:opacity-60"
                            >
                                Turn off two-factor sign-in
                            </button>
                        )}
                    </Form>
                </>
            ) : hasSetupData ? (
                <button
                    type="button"
                    onClick={() => setShowSetup(true)}
                    className={outline}
                >
                    <ShieldCheck className="size-4" aria-hidden="true" />
                    Continue setup
                </button>
            ) : (
                <Form
                    {...enable.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setShowSetup(true)}
                >
                    {({ processing }) => (
                        <button
                            type="submit"
                            disabled={processing}
                            className={outline}
                        >
                            <ShieldCheck
                                className="size-4"
                                aria-hidden="true"
                            />
                            {processing
                                ? 'Starting…'
                                : 'Turn on two-factor sign-in'}
                        </button>
                    )}
                </Form>
            )}

            <TwoFactorSetupModal
                isOpen={showSetup}
                onClose={() => setShowSetup(false)}
                requiresConfirmation={security.requiresConfirmation}
                twoFactorEnabled={security.twoFactorEnabled}
                qrCodeSvg={qrCodeSvg}
                manualSetupKey={manualSetupKey}
                clearSetupData={clearSetupData}
                fetchSetupData={fetchSetupData}
                errors={errors}
            />
        </section>
    );
}

/** "Delete my account" and its confirm box, as in the design. The password is asked for once more. */
export function DeleteAccount({ points }: { points: number | null }) {
    const [asking, setAsking] = useState(false);

    if (!asking) {
        return (
            <button
                type="button"
                onClick={() => setAsking(true)}
                className="min-h-11 cursor-pointer text-sm font-bold text-[#8F3212]"
            >
                Delete my account
            </button>
        );
    }

    return (
        <Form
            {...deleteAccount.form()}
            options={{ preserveScroll: true }}
            role="alertdialog"
            aria-label="Delete account"
            className="flex w-full flex-col gap-3 rounded-[20px] border-2 border-ember-danger bg-white p-5"
        >
            {({ errors, processing }) => (
                <>
                    <span className="text-[17px] font-bold text-[#7A1F15]">
                        Delete your account?
                    </span>
                    <span className="text-sm leading-normal text-ember-text">
                        This removes your saved addresses, favorites, saved
                        cards
                        {points
                            ? ` and ${points.toLocaleString('en-US')} reward points`
                            : ''}
                        . You’ll be signed out. Past orders stay on our books
                        without your name, for tax records. It can’t be undone.
                    </span>
                    <Field
                        label="Your password, to confirm"
                        htmlFor="delete_password"
                        error={errors.password}
                    >
                        <PasswordField
                            id="delete_password"
                            name="password"
                            autoComplete="current-password"
                            autoFocus
                            invalid={!!errors.password}
                        />
                    </Field>
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            onClick={() => setAsking(false)}
                            className="h-[46px] cursor-pointer rounded-full bg-ember-charcoal px-5 font-bold text-ember-cream"
                        >
                            Keep my account
                        </button>
                        <button
                            type="submit"
                            disabled={processing}
                            className="h-[46px] cursor-pointer rounded-full border-[1.5px] border-ember-danger bg-white px-5 font-bold text-ember-danger disabled:opacity-60"
                        >
                            {processing ? 'Deleting…' : 'Yes, delete it'}
                        </button>
                    </div>
                </>
            )}
        </Form>
    );
}
