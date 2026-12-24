import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';
import { setCountry } from './lib/country';
import { registerInstallApp } from './lib/install-app';
import { type CountryProfile } from './types';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        // The instance's country profile, for the plain formatters in lib/country.ts.
        setCountry(props.initialPage.props.country as CountryProfile | undefined);

        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: 'var(--primary)',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// Installable as an app: catch the browser's install offer and register the service worker.
registerInstallApp();
