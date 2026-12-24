import { useSyncExternalStore } from 'react';

/**
 * Installing the portal as an app (owner 2026-12-24). Android and desktop Chrome/Edge fire `beforeinstallprompt`
 * once, early in the page's life, so it is caught here at start-up and kept for the "Install app" menu item. iPhone
 * Safari has no such event: there the item explains Share → Add to Home Screen.
 */

interface InstallPromptEvent extends Event {
    prompt(): Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

let deferred: InstallPromptEvent | null = null;
const listeners = new Set<() => void>();
const notify = () => listeners.forEach((listener) => listener());

export function registerInstallApp(): void {
    if (typeof window === 'undefined') {
        return;
    }

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferred = event as InstallPromptEvent;
        notify();
    });

    window.addEventListener('appinstalled', () => {
        deferred = null;
        notify();
    });

    // Production only: in development the worker would get in the way of Vite's hot reload.
    if (import.meta.env.PROD && 'serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js').catch(() => {
                // Not installable this time; the portal itself works as normal.
            });
        });
    }
}

const standalone = (): boolean =>
    window.matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true;

const iosSafari = (): boolean => {
    const ua = navigator.userAgent;
    const ios = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

    return ios && !/CriOS|FxiOS|EdgiOS/.test(ua);
};

export type InstallMode = 'prompt' | 'ios' | null;

const snapshot = (): InstallMode => {
    if (standalone()) {
        return null;
    }

    if (deferred) {
        return 'prompt';
    }

    return iosSafari() ? 'ios' : null;
};

const subscribe = (listener: () => void) => {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
};

/** How this device can install the portal: the browser's own prompt, iPhone instructions, or not at all. */
export function useInstallApp(): { mode: InstallMode; install: () => Promise<void> } {
    const mode = useSyncExternalStore(subscribe, snapshot, () => null);

    const install = async () => {
        if (!deferred) {
            return;
        }

        const event = deferred;
        deferred = null;
        await event.prompt();
        await event.userChoice.catch(() => undefined);
        notify();
    };

    return { mode, install };
}
