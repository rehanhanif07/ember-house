import { Form, Head, Link } from '@inertiajs/react';
import {
    AuthTabs,
    Checkbox,
    Field,
    PasswordField,
    SubmitButton,
    fieldClass,
} from '@/components/auth/auth-fields';
import PasskeyVerify from '@/components/passkey-verify';
import { login, register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    return (
        <>
            <Head title="Sign in" />

            <AuthTabs
                current="signin"
                signInHref={login().url}
                registerHref={register().url}
            />

            {status && (
                <p
                    role="status"
                    className="rounded-[14px] bg-[#E3F0D8] px-3.5 py-3 text-sm font-bold text-ember-success"
                >
                    {status}
                </p>
            )}

            <PasskeyVerify separator="or with email" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-4"
            >
                {({ processing, errors }) => (
                    <>
                        <Field
                            label="Email"
                            htmlFor="email"
                            error={errors.email}
                        >
                            <input
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoFocus
                                autoComplete="email"
                                placeholder="you@email.com"
                                aria-invalid={!!errors.email}
                                aria-describedby={
                                    errors.email ? 'email-error' : undefined
                                }
                                className={fieldClass(!!errors.email)}
                            />
                        </Field>

                        <Field
                            label="Password"
                            htmlFor="password"
                            error={errors.password}
                            aside={
                                canResetPassword && (
                                    <Link
                                        href={request()}
                                        className="text-[13px] font-bold text-ember-link"
                                    >
                                        Forgot password?
                                    </Link>
                                )
                            }
                        >
                            <PasswordField
                                id="password"
                                name="password"
                                required
                                autoComplete="current-password"
                                placeholder="Your password"
                                invalid={!!errors.password}
                            />
                        </Field>

                        <Checkbox name="remember">Keep me signed in</Checkbox>

                        <SubmitButton
                            processing={processing}
                            processingLabel="Signing in…"
                        >
                            Sign in
                        </SubmitButton>
                    </>
                )}
            </Form>

            <p className="text-center text-sm text-ember-text">
                New to Ember House?{' '}
                <Link href={register()} className="font-bold text-ember-link">
                    Create an account
                </Link>
            </p>
        </>
    );
}

Login.layout = {
    title: 'Welcome back',
    description: 'Sign in to order, track your food and book tables.',
    panel: 'signin',
};
