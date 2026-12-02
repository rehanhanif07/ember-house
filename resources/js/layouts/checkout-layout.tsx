import type { ReactNode } from 'react';
import { CheckoutHeader } from '@/components/site/checkout-header';
import { SiteFooter } from '@/components/site/site-footer';

export default function CheckoutLayout({ children }: { children: ReactNode }) {
    return (
        <div className="min-h-screen bg-ember-cream font-sans text-ember-charcoal">
            <CheckoutHeader />
            {children}
            <SiteFooter />
        </div>
    );
}
