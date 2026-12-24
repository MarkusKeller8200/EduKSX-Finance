import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { FileUp, LayoutGrid, Settings } from 'lucide-react';
import AppLogo from './app-logo';

export function AppSidebar() {
    const { auth, version } = usePage<SharedData>().props;
    const items: NavItem[] = [{ title: 'Übersicht', url: '/', icon: LayoutGrid }];
    if (auth.can.import) {
        items.push({ title: 'Excel importieren', url: '/import', icon: FileUp });
    }
    items.push({ title: 'Einstellungen', url: '/einstellungen', icon: Settings });

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>
            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>
            <SidebarFooter>
                <p className="text-muted-foreground px-2 text-xs group-data-[collapsible=icon]:hidden">Version {version}</p>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
