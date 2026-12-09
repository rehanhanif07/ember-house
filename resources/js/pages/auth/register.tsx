import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    AuthTabs,
    Checkbox,
    Field,
    PasswordField,
    PasswordStrength,
    SubmitButton,
    fieldClass,
} from '@/components/auth/auth-fields';
import { BirthdayFields } from '@/components/birthday-fields';
import type { ClubOffer } from '@/lib/club';
import { login, policies, register } from '@/routes';
import { store } from '@/routes/register';
import { region } from '@/lib/region';

type Props = {
    passwordRules: string;
    club: ClubOffer | null;
};

export default function Register({ passwordRules, club }: Props) {
    const [password, setPassword] = useState('');

    return (
        <>
            <Head title="Create an account" />

            <AuthTabs
                current="register"
                signInHref={login().url}
                registerHref={register().url}
            />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                disableWhileProcessing
                className="flex flex-col gap-3.5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid grid-cols-2 gap-3">
                            <Field
                                label="First name"
                                htmlFor="first_name"
                                error={errors.first_name}
                            >
                                <input
                                    id="first_name"
                                    name="first_name"
                                    required
                                    autoFocus
                                    autoComplete="given-name"
                                    placeholder="Ayesha"
                                    aria-invalid={!!errors.first_name}
                                    className={fieldClass(!!errors.first_name)}
                                />
                            </Field>
                            <Field
                                label="Last name"
                                htmlFor="last_name"
                                error={errors.last_name}
                            >
                                <input
                                    id="last_name"
                                    name="last_name"
                                    required
                                    autoComplete="family-name"
                                    placeholder="Khan"
                                    aria-invalid={!!errors.last_name}
                                    className={fieldClass(!!errors.last_name)}
                                />
                            </Field>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field
                                label="Mobile number"
                                htmlFor="phone"
                                error={errors.phone}
                            >
                                <input
                                    id="phone"
                                    name="phone"
                                    type="tel"
                                    required
                                    autoComplete="tel"
                                    placeholder={region().phoneExample}
                                    aria-invalid={!!errors.phone}
                                    className={fieldClass(!!errors.phone)}
                                />
                            </Field>

                            <Field
                                label="Email"
                                htmlFor="email"
                                error={errors.email}
                            >
                                <input
                                    id="email"
                                    name="email"
                                    type="email"
                                    required
                                    autoComplete="email"
                                    placeholder="you@email.com"
                                    aria-invalid={!!errors.email}
                                    className={fieldClass(!!errors.email)}
                                />
                            </Field>
                        </div>

                        <Field
                            label="Password"
                            htmlFor="password"
                            error={errors.password}
                        >
                            <PasswordField
                                id="password"
                                name="password"
                                required
                                autoComplete="new-password"
                                placeholder="8 or more characters"
                                passwordrules={passwordRules}
                                value={password}
                                onChange={(e) => setPassword(e.target.value)}
                                invalid={!!errors.password}
                            />
                            <PasswordStrength password={password} />
                        </Field>

                        {club?.treat && (
                            <BirthdayFields
                                error={errors.birthday}
                                className={fieldClass(!!errors.birthday)}
                            />
                        )}

                        <div className="flex flex-col gap-1">
                            <Checkbox name="terms" invalid={!!errors.terms}>
                                I agree to the{' '}
                                <a
                                    href={policies('terms').url}
                                    target="_blank"
                                    className="underline"
                                >
                                    terms
                                </a>{' '}
                                and{' '}
                                <a
                                    href={policies('privacy').url}
                                    target="_blank"
                                    className="underline"
                                >
                                    privacy policy
                                </a>
                                .
                            </Checkbox>
                            {errors.terms && (
                                <span className="text-[13px] text-ember-danger">
                                    {errors.terms}
                                </span>
                            )}
                        </div>

                        <SubmitButton
                            processing={processing}
                            processingLabel="Creating your account…"
                        >
                            Create account
                        </SubmitButton>
                    </>
                )}
            </Form>

            <p className="text-center text-sm text-ember-text">
                Already have an account?{' '}
                <Link href={login()} className="font-bold text-ember-link">
                    Sign in
                </Link>
            </p>
        </>
    );
}

Register.layout = {
    title: 'Create your account',
    description:
        'Order faster, track deliveries and book tables. We only use your number to reach you about orders and bookings.',
    panel: 'join',
};
