import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import {
    Field,
    PasswordField,
    PasswordStrength,
    SubmitButton,
    fieldClass,
} from '@/components/auth/auth-fields';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    const [password, setPassword] = useState('');

    return (
        <>
            <Head title="Choose a new password" />

            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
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
                                autoComplete="email"
                                value={email}
                                readOnly
                                aria-invalid={!!errors.email}
                                className={`${fieldClass(!!errors.email)} bg-ember-sand text-ember-text`}
                            />
                        </Field>

                        <Field
                            label="New password"
                            htmlFor="password"
                            error={errors.password}
                        >
                            <PasswordField
                                id="password"
                                name="password"
                                required
                                autoFocus
                                autoComplete="new-password"
                                placeholder="8 or more characters"
                                passwordrules={passwordRules}
                                value={password}
                                onChange={(e) => setPassword(e.target.value)}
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
                                required
                                autoComplete="new-password"
                                placeholder="Same password"
                                passwordrules={passwordRules}
                                invalid={!!errors.password_confirmation}
                            />
                        </Field>

                        <SubmitButton
                            processing={processing}
                            processingLabel="Saving…"
                        >
                            Save new password
                        </SubmitButton>
                    </>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Choose a new password',
    description: 'Pick something you haven’t used here before.',
};
