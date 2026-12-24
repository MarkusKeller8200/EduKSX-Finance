import { infoGroup, navGroups } from '@/navigation';
import { type SharedData } from '@/types';
import {
    Alert,
    APPEARANCE_COMMAND,
    AppearanceButton,
    AppFooter,
    BrandWordmark,
    type BreadcrumbItem,
    Breadcrumbs,
    cn,
    ColorSchemeToggle,
    type CommandItem,
    CommandPaletteButton,
    ContrastToggle,
    FullscreenButton,
    SidebarLayout,
    SideNav,
    SideNavHeader,
    SideNavUser,
    useColorScheme,
    useContrast,
    useViewAlign,
    useViewWidth,
    viewAlignClass,
    ViewAlignToggle,
    viewWidthClass,
    ViewWidthToggle,
} from '@eduksx/ui';
import { CircleHelp, LogOut, Map, Settings } from '@eduksx/ui/lucide';
import { Head, router, usePage } from '@inertiajs/react';
import { type MouseEvent, type ReactNode } from 'react';

interface Props {
    /** Titel des Browser-Tabs */
    title: string;
    /** id des aktiven Menüeintrags */
    current?: string;
    breadcrumbs?: BreadcrumbItem[];
    children: ReactNode;
}

/** Adressen, die keine Inertia-Seiten sind (Dateien, API) */
const PLAIN = /^\/(belege\/|api\/(?!docs)|bestaetigen)|\/export$/;

/** Links der EduKSX-UI-Bausteine sind gewöhnliche `<a>`: ohne Neuladen der Seite öffnen. */
function visit(e: MouseEvent) {
    const link = (e.target as Element).closest?.('a[href]');
    if (!(link instanceof HTMLAnchorElement) || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if (
        (link.target && link.target !== '_self') ||
        link.hasAttribute('download') ||
        link.origin !== window.location.origin ||
        PLAIN.test(link.pathname)
    )
        return;
    if (link.hash && link.pathname === window.location.pathname) return;
    e.preventDefault();
    router.visit(link.href);
}

export default function AppLayout({ title, current, breadcrumbs = [], children }: Props) {
    const props = usePage<SharedData>().props;
    const { auth, flash, links, version, build } = props;
    const [scheme, setScheme] = useColorScheme();
    const [contrast, setContrast] = useContrast();
    const [view, setView] = useViewWidth();
    const [align] = useViewAlign();
    const width = viewWidthClass(view);
    const user = auth.user;

    const groups = navGroups(props);
    const commands: CommandItem[] = [...groups, infoGroup].flatMap((g) => {
        const open = (id: string, label: string, href: string, group: string) => ({
            id,
            group,
            label,
            icon: g.icon,
            suggested: g.id !== 'info',
            onSelect: () => router.visit(href),
        });
        return [
            ...(g.href ? [open(g.id, g.label, g.href, 'Seiten')] : []),
            ...(g.items ?? []).flatMap((i) => (i.href ? [open(i.id, `${g.id === 'info' ? '' : `${g.label} `}${i.label}`, i.href, g.label)] : [])),
        ];
    });

    return (
        <div onClick={visit}>
            <Head title={title} />
            <a href="#inhalt" className="bg-background sr-only z-50 rounded-md p-3 focus:not-sr-only focus:fixed focus:top-2 focus:left-2">
                Zum Inhalt springen
            </a>
            <SidebarLayout
                header={
                    <SideNavHeader
                        brand={<BrandWordmark brand="education" suffix="Finance" />}
                        organization={user?.organization ?? undefined}
                        homeHref="/"
                    />
                }
                nav={<SideNav groups={groups} current={current} storageKey="finance" />}
                footer={
                    user && (
                        <SideNavUser
                            name={user.name}
                            detail={user.email}
                            items={[
                                { id: 'settings', label: 'Mein Konto', icon: <Settings />, onSelect: () => router.visit('/einstellungen') },
                                { id: 'help', label: 'Hilfe', icon: <CircleHelp />, onSelect: () => router.visit('/hilfe') },
                                { id: 'sitemap', label: 'Sitemap', icon: <Map />, onSelect: () => router.visit('/sitemap') },
                                {
                                    id: 'logout',
                                    label: 'Abmelden',
                                    icon: <LogOut />,
                                    separatorBefore: true,
                                    onSelect: () => router.post('/abmelden'),
                                },
                            ]}
                        />
                    )
                }
                topbar={
                    <div className="flex min-w-0 flex-1 items-center justify-between gap-3">
                        <div className="min-w-0 overflow-hidden">
                            <Breadcrumbs items={breadcrumbs.length > 0 ? breadcrumbs : [{ label: title }]} />
                        </div>
                        <div className="flex shrink-0 items-center gap-1">
                            <CommandPaletteButton items={[...commands, APPEARANCE_COMMAND]} />
                            {/* Hülle, weil die Bausteine ihre eigene Anzeige setzen; auf dem Handy über «Darstellung» */}
                            <div className="desk:flex hidden items-center gap-1">
                                <ViewWidthToggle value={view} onChange={setView} />
                                <ViewAlignToggle />
                                <FullscreenButton />
                                <ColorSchemeToggle value={scheme} onChange={setScheme} />
                            </div>
                            <ContrastToggle value={contrast} onChange={setContrast} />
                            <AppearanceButton />
                        </div>
                    </div>
                }
            >
                <div className="flex min-h-full flex-1 flex-col">
                    <main
                        id="inhalt"
                        tabIndex={-1}
                        className={cn('desk:p-6 flex w-full min-w-0 flex-1 flex-col gap-5 p-4 outline-none', width, viewAlignClass(align, true))}
                    >
                        {flash.success && (
                            <Alert variant="success" announce>
                                {flash.success}
                            </Alert>
                        )}
                        {flash.error && (
                            <Alert variant="destructive" announce>
                                {flash.error}
                            </Alert>
                        )}
                        {children}
                    </main>
                    <AppFooter
                        version={version}
                        stage="alpha"
                        build={build ?? undefined}
                        versionHref="/versionen"
                        helpHref="/hilfe"
                        privacyHref="/datenschutz"
                        legalHref="/rechtliches"
                        sourceUrl={links.source}
                        issuesUrl={links.issues || undefined}
                        links={[
                            { label: 'Impressum', href: '/impressum' },
                            { label: 'Daten: nicht freigegeben', href: '/rechtliches#datenlizenz' },
                            { label: 'KI-Hinweise', href: '/ki-hinweise' },
                            { label: 'API', href: '/api/docs' },
                            { label: 'Entwickler', href: '/entwickler' },
                            ...(links.pages ? [{ label: 'Projektseite', href: links.pages, external: true }] : []),
                            ...(links.support ? [{ label: 'Unterstützen', href: links.support, external: true }] : []),
                            { label: 'Sitemap', href: '/sitemap' },
                        ]}
                        widthClassName={cn(width, viewAlignClass(align, true))}
                    />
                </div>
            </SidebarLayout>
        </div>
    );
}
