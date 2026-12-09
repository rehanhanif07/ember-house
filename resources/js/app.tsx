import { createInertiaApp, router } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { CartProvider } from '@/lib/cart';
import { setCurrencySign } from '@/lib/menu';
import { setRegion } from '@/lib/region';
import AuthLayout from '@/layouts/auth-layout';
import CheckoutLayout from '@/layouts/checkout-layout';
import SiteLayout from '@/layouts/site-layout';
import { configureEcho } from '@laravel/echo-react';

// "localhost" in .env means this computer. A tablet has to ask the computer it opened the site from.
const wsHost = import.meta.env.VITE_REVERB_HOST;

configureEcho({
    broadcaster: 'reverb',
    ...(wsHost === 'localhost' && typeof window !== 'undefined'
        ? { wsHost: window.location.hostname }
        : {}),
});

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'home' ||
                name === 'contact' ||
                name === 'policies' ||
                name === 'not-found' ||
                name === 'account' ||
                name === 'menu' ||
                name === 'orders/show' ||
                name === 'reservations/create' ||
                name === 'reservations/show':
                return SiteLayout;
            case name === 'checkout' ||
                name === 'orders/pay' ||
                name === 'reservations/card':
                return CheckoutLayout;
            // Staff screens and the rider's phone page draw their own frame.
            case name.startsWith('staff/') || name === 'rider':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            default:
                return SiteLayout;
        }
    },
    strictMode: true,
    withApp(app, { page }) {
        setCurrencySign(page.props.currency);
        setRegion(page.props.region);

        return (
            <CartProvider>
                <TooltipProvider delayDuration={0}>
                    {app}
                    <Toaster />
                </TooltipProvider>
            </CartProvider>
        );
    },
    progress: {
        color: '#E85D2A',
    },
});

// Each visit brings the currency sign, in case it changed.
router.on('navigate', (event) => {
    setCurrencySign(event.detail.page.props.currency);
    setRegion(event.detail.page.props.region);
});

// This will set light / dark mode on load...
initializeTheme();
