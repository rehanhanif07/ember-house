import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            region: import('@/lib/region').Region;
            site: { address: string; cityLine: string; phone: string };
            /** Show the chat assistant. */
            chatbot: boolean;
            /** Free-text chat questions go to the AI. */
            chatbotAi: boolean;
            /** The currency sign, like "$" or "Rs". */
            currency: string;
            [key: string]: unknown;
        };
    }
}
