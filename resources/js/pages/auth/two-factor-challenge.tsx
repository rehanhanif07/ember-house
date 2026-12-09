import { Form, Head, setLayoutProps } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { Smartphone } from 'lucide-react';
import { useRef, useState } from 'react';
import { Field, SubmitButton, fieldClass } from '@/components/auth/auth-fields';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';
import { store } from '@/routes/two-factor/login';

/** After the password, for people who turned on two-factor sign-in: the code from their phone. */
export default function TwoFactorChallenge() {
    const [recovery, setRecovery] = useState(false);
    const [code, setCode] = useState('');
    const codeBox = useRef<HTMLDivElement>(null);

    setLayoutProps(
        recovery
            ? {
                  title: 'Use a recovery code',
                  description:
                      'Lost your phone? Type one of the recovery codes you saved when you turned on two-factor sign-in. Each code works once.',
              }
            : {
                  title: 'Enter your code',
                  description:
                      'Open the authenticator app on your phone and type the 6-digit code for Ember House.',
              },
    );

    return (
        <>
            <Head title="Two-factor sign-in" />

            <Form
                {...store.form()}
                resetOnError
                resetOnSuccess={!recovery}
                className="flex flex-col gap-4"
            >
                {({ errors, processing, clearErrors }) => (
                    <>
                        {recovery ? (
                            <Field
                                label="Recovery code"
                                htmlFor="recovery_code"
                                error={errors.recovery_code}
                            >
                                <input
                                    id="recovery_code"
                                    name="recovery_code"
                                    type="text"
                                    required
                                    autoFocus
                                    autoComplete="one-time-code"
                                    spellCheck={false}
                                    placeholder="abcd1234-efgh5678"
                                    aria-invalid={!!errors.recovery_code}
                                    className={`${fieldClass(!!errors.recovery_code)} font-mono tracking-wide`}
                                />
                            </Field>
                        ) : (
                            <div
                                ref={codeBox}
                                className="flex flex-col items-center gap-3 rounded-[20px] border border-ember-line bg-white px-4 py-5"
                            >
                                <span
                                    aria-hidden="true"
                                    className="flex size-11 items-center justify-center rounded-2xl bg-[#FBE3D6] text-ember-link"
                                >
                                    <Smartphone className="size-5" />
                                </span>
                                <InputOTP
                                    name="code"
                                    maxLength={OTP_MAX_LENGTH}
                                    value={code}
                                    onChange={setCode}
                                    // The 6th digit signs in straight away; the button stays for slow connections.
                                    onComplete={() =>
                                        window.setTimeout(() =>
                                            codeBox.current
                                                ?.closest('form')
                                                ?.requestSubmit(),
                                        )
                                    }
                                    disabled={processing}
                                    pattern={REGEXP_ONLY_DIGITS}
                                    autoFocus
                                    aria-label="6-digit code"
                                    aria-invalid={!!errors.code}
                                >
                                    <InputOTPGroup className="gap-2">
                                        {Array.from(
                                            { length: OTP_MAX_LENGTH },
                                            (_, index) => (
                                                <InputOTPSlot
                                                    key={index}
                                                    index={index}
                                                    className={`size-12 rounded-[14px] border-[1.5px] bg-white font-display text-[22px] font-semibold text-ember-charcoal shadow-none ring-ember-flame first:rounded-[14px] last:rounded-[14px] ${errors.code ? 'border-ember-danger' : 'border-[#D9CCB9]'} ring-offset-0 data-[active=true]:ring-2`}
                                                />
                                            ),
                                        )}
                                    </InputOTPGroup>
                                </InputOTP>
                                {errors.code && (
                                    <span
                                        role="alert"
                                        className="text-[13px] text-ember-danger"
                                    >
                                        {errors.code}
                                    </span>
                                )}
                            </div>
                        )}

                        <SubmitButton
                            processing={processing}
                            processingLabel="Checking…"
                        >
                            Sign in
                        </SubmitButton>

                        <p className="text-center text-sm text-ember-text">
                            {recovery
                                ? 'Have your phone?'
                                : 'Can’t use your phone?'}{' '}
                            <button
                                type="button"
                                onClick={() => {
                                    setRecovery(!recovery);
                                    setCode('');
                                    clearErrors();
                                }}
                                className="cursor-pointer font-bold text-ember-link"
                            >
                                {recovery
                                    ? 'Enter the 6-digit code'
                                    : 'Use a recovery code'}
                            </button>
                        </p>
                    </>
                )}
            </Form>
        </>
    );
}
