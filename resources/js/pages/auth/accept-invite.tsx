import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import {
    Field,
    PasswordField,
    PasswordStrength,
    SubmitButton,
} from '@/components/auth/auth-fields';

type Props = {
    name: string;
    email: string;
    role: string;
    action: string;
    passwordRules: string;
};

export default function AcceptInvite({
    name,
    email,
    role,
    action,
    passwordRules,
}: Props) {
    const [password, setPassword] = useState('');

    return (
        <>
            <Head title="Join the team" />
            <p className="rounded-2xl bg-ember-sand px-4 py-3 text-sm">
                {name} · {role}
                <span className="block text-ember-text">
                    You’ll sign in with {email}
                </span>
            </p>
            <Form action={action} method="post" className="flex flex-col gap-4">
                {({ processing, errors }) => (
                    <>
                        <Field
                            label="Password"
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
                        <SubmitButton
                            processing={processing}
                            processingLabel="Setting up…"
                        >
                            Join the team
                        </SubmitButton>
                    </>
                )}
            </Form>
        </>
    );
}

AcceptInvite.layout = {
    title: 'Welcome to the team',
    description: 'Choose a password to finish setting up your account.',
};
