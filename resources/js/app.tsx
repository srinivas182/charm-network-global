import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import ActionFeedback from './components/cng/action-feedback';
import { initializeTheme } from './hooks/use-appearance';
import { setDictionary } from './lib/i18n';
import { registerServiceWorker } from './lib/pwa';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'Charm Network Global';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        const root = createRoot(el);

        // The page's language strings are set before the page renders, so every __() call sees them.
        root.render(
            <App {...props}>
                {({ Component, props: pageProps, key }) => {
                    setDictionary((pageProps as { translations?: Record<string, string> }).translations);
                    document.documentElement.lang = (pageProps as { locale?: string }).locale ?? 'en';

                    return (
                        <>
                            <Component key={key} {...pageProps} />
                            <ActionFeedback />
                        </>
                    );
                }}
            </App>,
        );
    },
    progress: {
        color: '#990000',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// Installable app and phone notifications.
registerServiceWorker();
