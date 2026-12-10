import type { Auth, Site } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            site: Site;
            auth: Auth;
            /** A guest is a temporary session with no account: quotes can be viewed and created, nothing is saved. */
            guest: boolean;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
