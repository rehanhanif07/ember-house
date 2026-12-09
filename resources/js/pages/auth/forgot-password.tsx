import { Form, Head, Link } from '@inertiajs/react';
import { Field, SubmitButton, fieldClass } from '@/components/auth/auth-fields';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    return (
        <>
            <Head title="Forgot password" />

            {status && (
                <p
                    role="status"
                    className="rounded-[14px] bg-[#E3F0D8] px-3.5 py-3 text-sm font-bold text-ember-success"
                >
                    {status} Check your inbox, and your spam folder if it isn’t
                    there in a minute.
                </p>
            )}

            <Form {...email.form()} className="flex flex-col gap-4">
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

                        <SubmitButton
                            processing={processing}
                            processingLabel="Sending…"
                        >
                            Email me a reset link
                        </SubmitButton>
                    </>
                )}
            </Form>

            <p className="text-center text-sm text-ember-text">
                Remembered it?{' '}
                <Link href={login()} className="font-bold text-ember-link">
                    Back to sign in
                </Link>
            </p>
        </>
    );
}

ForgotPassword.layout = {
    title: 'Forgot your password?',
    description:
        'Enter the email you signed up with and we’ll send you a link to choose a new one.',
};
