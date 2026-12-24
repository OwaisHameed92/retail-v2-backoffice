import { AssistantPanel } from '@/components/app/assistant/assistant-panel';
import { AppNotificationsMenu } from '@/components/app/notifications/app-notifications-menu';
import { InstallAppHelp } from '@/components/shell/install-app-menu';
import { AccountTrigger, HelpMenu, SearchTrigger, Topbar, TopbarDivider } from '@/components/shell/topbar';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { UserMenuContent } from '@/components/user-menu-content';
import { localPlaces } from '@/lib/country-text';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { useEffect, useState } from 'react';

/** Business portal top bar (light, mint wash): menu button, "Ask anything" (the portal assistant, module 6.2, for users with `ai.use`; ⌘K opens it), help, notifications, account menu. */
export function AppSidebarHeader() {
    const { auth, companyRole, abilities } = usePage<SharedData>().props;
    const canAsk = (abilities ?? []).includes('ai.use');
    const [assistantOpen, setAssistantOpen] = useState(false);

    useEffect(() => {
        if (!canAsk) {
            return;
        }
        const onKey = (event: KeyboardEvent) => {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                setAssistantOpen(true);
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [canAsk]);

    return (
        <>
            <Topbar
                home="/app"
                search={
                    canAsk ? (
                        <SearchTrigger
                            placeholder={localPlaces('Ask anything, e.g. top sellers in Leeds')}
                            shortPlaceholder="Ask anything…"
                            icon={Sparkles}
                            onClick={() => setAssistantOpen(true)}
                        />
                    ) : undefined
                }
                actions={
                    <>
                        <AppNotificationsMenu />
                        <HelpMenu />
                        <TopbarDivider />
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <AccountTrigger
                                    name={auth.user.name}
                                    subtitle={companyRole ? companyRole.charAt(0).toUpperCase() + companyRole.slice(1) : undefined}
                                />
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-64" sideOffset={8}>
                                <UserMenuContent user={auth.user} />
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </>
                }
            />
            {canAsk && <AssistantPanel open={assistantOpen} onOpenChange={setAssistantOpen} />}
            <InstallAppHelp />
        </>
    );
}
