import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { ChatWidget } from '@/components/chat/chat-widget';
import { SiteFooter } from '@/components/site/site-footer';
import { SiteHeader } from '@/components/site/site-header';

/** Customer-facing pages: dark header, cream page, footer. */
export default function SiteLayout({ children }: { children: ReactNode }) {
    const { chatbot } = usePage().props;

    return (
        <div className="min-h-screen bg-ember-cream font-sans text-ember-charcoal">
            <a
                href="#main"
                className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:rounded-full focus:bg-ember-gold focus:px-4 focus:py-2 focus:font-bold"
            >
                Skip to content
            </a>
            <SiteHeader />
            {children}
            <SiteFooter />
            {chatbot && <ChatWidget />}
        </div>
    );
}
