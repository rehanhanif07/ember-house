import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { CartProvider } from '@/lib/cart';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import CheckoutLayout from '@/layouts/checkout-layout';
import SiteLayout from '@/layouts/site-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { configureEcho } from '@laravel/echo-react';

configureEcho({
    broadcaster: 'reverb',
});

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'home' ||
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
            // Staff screens draw their own frame (StaffShell).
            case name.startsWith('staff/'):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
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

// This will set light / dark mode on load...
initializeTheme();
