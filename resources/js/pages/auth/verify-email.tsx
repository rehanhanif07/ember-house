import { Form, Head, Link, usePage } from '@inertiajs/react';
import { MailCheck } from 'lucide-react';
import { SubmitButton } from '@/components/auth/auth-fields';
import { home, logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    const { auth } = usePage().props;
    const email = (auth?.user as { email?: string } | null)?.email;

    return (
        <>
            <Head title="Check your email" />

            <div className="flex items-start gap-3.5 rounded-[20px] border border-ember-line bg-white p-5">
                <span
                    aria-hidden="true"
                    className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-[#FBE3D6] text-ember-link"
                >
                    <MailCheck className="size-5" />
                </span>
                <p className="text-[15px] leading-normal text-ember-text">
                    We sent a link to{' '}
                    <strong className="text-ember-charcoal">
                        {email ?? 'your email address'}
                    </strong>
                    . Open it to confirm it’s you. It can take a minute, and
                    sometimes lands in spam.
                </p>
            </div>

            {status === 'verification-link-sent' && (
                <p
                    role="status"
                    className="rounded-[14px] bg-[#E3F0D8] px-3.5 py-3 text-sm font-bold text-ember-success"
                >
                    A new link is on its way.
                </p>
            )}

            <Form {...send.form()} className="flex flex-col gap-4">
                {({ processing }) => (
                    <SubmitButton
                        processing={processing}
                        processingLabel="Sending…"
                    >
                        Send the link again
                    </SubmitButton>
                )}
            </Form>

            <div className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-sm">
                <Link href={home()} className="font-bold text-ember-link">
                    Back to the website
                </Link>
                <Link
                    href={logout()}
                    as="button"
                    className="cursor-pointer font-bold text-ember-text hover:text-ember-charcoal"
                >
                    Sign out
                </Link>
            </div>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Check your email',
    description: 'One last step: confirm your email address.',
    panel: 'join',
};
