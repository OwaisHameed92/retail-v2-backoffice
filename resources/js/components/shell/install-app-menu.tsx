import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useInstallApp, useInstallHelp } from '@/lib/install-app';
import { EllipsisVertical, Share, Smartphone, SquarePlus, type LucideIcon } from 'lucide-react';

/**
 * "Install app" for account menus (owner 2026-12-24). Shown on every phone that is not already running the portal as
 * an app: the browser's own install prompt when it has offered one, otherwise the steps (InstallAppHelp). On a
 * computer it shows only when the browser offers the install.
 */
export function InstallAppMenuItem() {
    const { mode, install } = useInstallApp();

    if (mode === null) {
        return null;
    }

    return (
        <DropdownMenuItem onSelect={() => void install()}>
            <Smartphone className="text-muted-foreground size-4" aria-hidden />
            Install app
        </DropdownMenuItem>
    );
}

/** The same, as a link-style button for the sign-in page (before login there is no account menu). Includes its steps window. */
export function InstallAppButton() {
    const { mode, install } = useInstallApp();

    if (mode === null) {
        return null;
    }

    return (
        <>
            <button
                type="button"
                onClick={() => void install()}
                className="text-muted-foreground hover:text-foreground focus-visible:ring-ring/40 mx-auto mt-4 flex items-center gap-1.5 rounded text-sm font-medium outline-none hover:underline focus-visible:ring-[3px]"
            >
                <Smartphone className="size-4" aria-hidden />
                Install the app
            </button>
            <InstallAppHelp />
        </>
    );
}

const steps: Record<'ios' | 'android', { icon: LucideIcon; text: string }[]> = {
    ios: [
        { icon: Share, text: 'Tap the Share button: at the bottom in Safari, in the address bar in Chrome.' },
        { icon: SquarePlus, text: 'Scroll down and tap “Add to Home Screen”, then “Add”.' },
    ],
    android: [
        { icon: EllipsisVertical, text: 'Tap the ⋮ menu at the top right of Chrome.' },
        { icon: SquarePlus, text: 'Tap “Install app” or “Add to Home screen”, then “Install”.' },
    ],
};

/** The install steps window. Mounted once next to the account menu, outside it, so it stays open when the menu closes. */
export function InstallAppHelp() {
    const { mode } = useInstallApp();
    const { open, setOpen } = useInstallHelp();
    const list = steps[mode === 'ios' ? 'ios' : 'android'];

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogContent className="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>Install the app</DialogTitle>
                    <DialogDescription>Add it to your Home Screen and open it like any other app, without the browser.</DialogDescription>
                </DialogHeader>
                <ol className="space-y-3 text-sm">
                    {list.map((step, index) => (
                        <li key={step.text} className="flex items-start gap-3">
                            <span className="bg-muted flex size-7 shrink-0 items-center justify-center rounded-full font-semibold">{index + 1}</span>
                            <span className="flex items-start gap-2 pt-1">
                                <step.icon className="text-muted-foreground mt-0.5 size-4 shrink-0" aria-hidden />
                                {step.text}
                            </span>
                        </li>
                    ))}
                </ol>
            </DialogContent>
        </Dialog>
    );
}

export default InstallAppMenuItem;
