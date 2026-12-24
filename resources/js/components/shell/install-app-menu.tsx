import { DropdownMenuItem, DropdownMenuSub, DropdownMenuSubContent, DropdownMenuSubTrigger } from '@/components/ui/dropdown-menu';
import { useInstallApp } from '@/lib/install-app';
import { Share, Smartphone, SquarePlus } from 'lucide-react';

/**
 * "Install app" for account menus (owner 2026-12-24). On Android and desktop it opens the browser's own install prompt;
 * on iPhone it shows the two taps, since Safari cannot be asked from a page. Hidden once the portal runs as an app,
 * and on browsers that cannot install it.
 */
export function InstallAppMenuItem() {
    const { mode, install } = useInstallApp();

    if (mode === 'prompt') {
        return (
            <DropdownMenuItem onSelect={() => void install()}>
                <Smartphone className="text-muted-foreground size-4" aria-hidden />
                Install app
            </DropdownMenuItem>
        );
    }

    if (mode === 'ios') {
        return (
            <DropdownMenuSub>
                <DropdownMenuSubTrigger>
                    <Smartphone className="text-muted-foreground size-4" aria-hidden />
                    Install app
                </DropdownMenuSubTrigger>
                <DropdownMenuSubContent className="w-60 space-y-2 p-3 text-sm">
                    <p className="font-medium">Add it to your Home Screen</p>
                    <p className="text-muted-foreground flex items-center gap-2">
                        <Share className="size-4 shrink-0" aria-hidden />
                        Tap Share in Safari’s toolbar
                    </p>
                    <p className="text-muted-foreground flex items-center gap-2">
                        <SquarePlus className="size-4 shrink-0" aria-hidden />
                        Then tap “Add to Home Screen”
                    </p>
                </DropdownMenuSubContent>
            </DropdownMenuSub>
        );
    }

    return null;
}

export default InstallAppMenuItem;
