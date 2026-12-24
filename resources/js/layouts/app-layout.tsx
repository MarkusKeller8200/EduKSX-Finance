import { type SharedData } from '@/types';
import {
    Alert,
    AppearanceButton,
    AppFooter,
    BrandWordmark,
    type BreadcrumbItem,
    Breadcrumbs,
    ColorSchemeToggle,
    ContrastToggle,
    type NavGroup,
    SidebarLayout,
    SideNav,
    SideNavHeader,
    SideNavUser,
    useColorScheme,
    useContrast,
} from '@eduksx/ui';
import { ChartColumn, FileUp, House, Landmark, LogIn, LogOut, Receipt, Settings, ShieldCheck, Wallet } from '@eduksx/ui/lucide';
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
    const { auth, flash, years, links, version, build } = usePage<SharedData>().props;
    const [scheme, setScheme] = useColorScheme();
    const [contrast, setContrast] = useContrast();
    const user = auth.user;

    const groups: NavGroup[] = user
        ? [
              { id: 'home', label: 'Übersicht', icon: <House />, href: '/' },
              ...(years.ledgers.length > 0
                  ? [
                        {
                            id: 'ledger',
                            label: 'Kostenkontrolle',
                            icon: <Receipt />,
                            color: 'var(--chart-2)',
                            items: years.ledgers.map((l) => ({ id: `ledger-${l.id}`, label: String(l.year), href: `/rechnungskontrolle/${l.id}` })),
                        },
                    ]
                  : []),
              ...(years.budgets.length > 0
                  ? [
                        {
                            id: 'budget',
                            label: 'Budget',
                            icon: <Wallet />,
                            color: 'var(--chart-1)',
                            items: years.budgets.map((b) => ({ id: `budget-${b.id}`, label: String(b.year), href: `/budget/${b.id}` })),
                        },
                    ]
                  : []),
              { id: 'commitments', label: 'Verpflichtungskredite', icon: <Landmark />, href: '/verpflichtungskredite' },
              {
                  id: 'reports',
                  label: 'Auswertung HRM2',
                  icon: <ChartColumn />,
                  color: 'var(--chart-3)',
                  items: [
                      ...years.ledgers.map((l) => ({ id: `report-${l.id}`, label: String(l.year), href: `/auswertung/${l.id}` })),
                      { id: 'guide', label: 'Kontierungshilfe', href: '/kontierung' },
                  ],
              },
              ...(auth.can.import ? [{ id: 'import', label: 'Excel importieren', icon: <FileUp />, href: '/import' }] : []),
              ...(auth.can.admin
                  ? [
                        {
                            id: 'admin',
                            label: 'Administration',
                            icon: <ShieldCheck />,
                            color: 'var(--chart-4)',
                            items: [
                                { id: 'admin-overview', label: 'Übersicht', href: '/admin' },
                                { id: 'admin-accounts', label: 'Konten und Rollen', href: '/admin/konten' },
                                { id: 'admin-cost-centers', label: 'Kostenstellen', href: '/admin/kostenstellen' },
                                { id: 'admin-settings', label: 'Einstellungen', href: '/admin/einstellungen' },
                            ],
                        },
                    ]
                  : []),
          ]
        : [{ id: 'login', label: 'Anmelden', icon: <LogIn />, href: '/anmelden' }];

    return (
        <div onClick={visit}>
            <Head title={title} />
            <a href="#inhalt" className="bg-background sr-only z-50 rounded-md p-3 focus:not-sr-only focus:fixed focus:top-2 focus:left-2">
                Zum Inhalt springen
            </a>
            <SidebarLayout
                header={<SideNavHeader brand={<BrandWordmark brand="education" suffix="Finance" />} homeHref="/" />}
                nav={<SideNav groups={groups} current={current} storageKey="finance" />}
                footer={
                    user && (
                        <SideNavUser
                            name={user.name}
                            detail={user.email}
                            items={[
                                { id: 'settings', label: 'Mein Konto', icon: <Settings />, onSelect: () => router.visit('/einstellungen') },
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
                            <ColorSchemeToggle value={scheme} onChange={setScheme} className="desk:inline-flex hidden" />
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
                        className="max-w-page-wide desk:p-6 mx-auto flex w-full min-w-0 flex-1 flex-col gap-5 p-4 outline-none"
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
                            { label: 'KI-Hinweise', href: '/ki-hinweise' },
                            { label: 'API', href: '/api/docs' },
                            { label: 'Entwickler', href: '/entwickler' },
                            ...(links.pages ? [{ label: 'Projektseite', href: links.pages, external: true }] : []),
                            ...(links.support ? [{ label: 'Unterstützen', href: links.support, external: true }] : []),
                            { label: 'Sitemap', href: '/sitemap' },
                        ]}
                        widthClassName="max-w-page-wide"
                    />
                </div>
            </SidebarLayout>
        </div>
    );
}
