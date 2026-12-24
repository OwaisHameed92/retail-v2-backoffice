import { useSyncExternalStore } from 'react';

/**
 * Installing the portal as an app (owner 2026-12-24). Android and desktop Chrome/Edge fire `beforeinstallprompt`, but
 * only once the visitor has spent a while on the site and tapped something, so it is caught here at start-up and kept
 * for the "Install app" menu item. Until then, and on iPhone (no such event in any iOS browser), the item opens the
 * steps instead: Chrome's ⋮ menu on Android, Share → Add to Home Screen on iPhone.
 */

interface InstallPromptEvent extends Event {
    prompt(): Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

let deferred: InstallPromptEvent | null = null;
let helpOpen = false;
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
        helpOpen = false;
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

const ios = (): boolean => /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

const android = (): boolean => /Android/i.test(navigator.userAgent);

/** prompt: the browser's own install offer. ios / android: the steps. null: already an app, or a computer without the offer. */
export type InstallMode = 'prompt' | 'ios' | 'android' | null;

const snapshot = (): InstallMode => {
    if (standalone()) {
        return null;
    }

    if (deferred) {
        return 'prompt';
    }

    // Android first: an Android user agent is never an iPhone, even where the platform check below would match.
    if (android()) {
        return 'android';
    }

    return ios() ? 'ios' : null;
};

const subscribe = (listener: () => void) => {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
};

/** How this device can install the portal, and the action for the "Install app" item. */
export function useInstallApp(): { mode: InstallMode; install: () => Promise<void> } {
    const mode = useSyncExternalStore(subscribe, snapshot, () => null);

    const install = async () => {
        if (!deferred) {
            helpOpen = true;
            notify();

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

/** The install steps window: opened from the menu item, kept outside the menu so it stays open when the menu closes. */
export function useInstallHelp(): { open: boolean; setOpen: (open: boolean) => void } {
    const open = useSyncExternalStore(
        subscribe,
        () => helpOpen,
        () => false,
    );

    return {
        open,
        setOpen: (value: boolean) => {
            helpOpen = value;
            notify();
        },
    };
}
