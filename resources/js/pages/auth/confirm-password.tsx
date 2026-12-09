import { Form, Head } from '@inertiajs/react';
import {
    Field,
    PasswordField,
    SubmitButton,
} from '@/components/auth/auth-fields';
import { store } from '@/routes/password/confirm';

export default function ConfirmPassword() {
    return (
        <>
            <Head title="Confirm it’s you" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-4"
            >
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
                                autoComplete="current-password"
                                placeholder="Your password"
                                invalid={!!errors.password}
                            />
                        </Field>

                        <SubmitButton
                            processing={processing}
                            processingLabel="Checking…"
                        >
                            Confirm
                        </SubmitButton>
                    </>
                )}
            </Form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Confirm it’s you',
    description:
        'You’re about to change something important, so please enter your password again.',
};
