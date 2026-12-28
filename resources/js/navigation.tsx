import { type SharedData } from '@/types';
import { type NavGroup, type SitemapPage } from '@eduksx/ui';
import { ChartColumn, FileText, FileUp, House, Info, Landmark, LogIn, Receipt, ShieldCheck, Wallet } from '@eduksx/ui/lucide';

/** Menü der Seitenleiste, nach den Rechten des Kontos. Grundlage auch für Suche und Sitemap. */
export function navGroups({ auth, years }: SharedData): NavGroup[] {
    if (!auth.user) return [{ id: 'login', label: 'Anmelden', icon: <LogIn />, href: '/anmelden' }];
    return [
        { id: 'home', label: 'Übersicht', icon: <House />, href: '/' },
        ...(years.ledgers.length > 0
            ? [
                  {
                      id: 'ledger',
                      label: 'Kostenkontrolle',
                      short: 'Kosten',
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
        ...(years.statements.length > 0
            ? [
                  {
                      id: 'statement',
                      label: 'Schulgemeinde',
                      short: 'Gemeinde',
                      icon: <FileText />,
                      color: 'var(--chart-5)',
                      items: years.statements.map((s) => ({ id: `statement-${s.id}`, label: s.label, href: `/schulgemeinde/${s.id}` })),
                  },
              ]
            : []),
        { id: 'commitments', label: 'Verpflichtungskredite', short: 'Kredite', icon: <Landmark />, href: '/verpflichtungskredite' },
        {
            id: 'reports',
            label: 'Auswertung HRM2',
            short: 'Auswertung',
            icon: <ChartColumn />,
            color: 'var(--chart-3)',
            items: [
                ...years.ledgers.map((l) => ({ id: `report-${l.id}`, label: String(l.year), href: `/auswertung/${l.id}` })),
                { id: 'guide', label: 'Kontierungshilfe', href: '/kontierung' },
            ],
        },
        ...(auth.can.import ? [{ id: 'import', label: 'Importieren', icon: <FileUp />, href: '/import' }] : []),
        ...(auth.can.admin
            ? [
                  {
                      id: 'admin',
                      label: 'Administration',
                      short: 'Admin',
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
    ];
}

/** Öffentliche Seiten, verlinkt in der Fusszeile */
export const infoGroup: NavGroup = {
    id: 'info',
    label: 'Informationen',
    icon: <Info />,
    items: [
        { id: 'help', label: 'Hilfe', href: '/hilfe' },
        { id: 'versions', label: 'Versionen', href: '/versionen' },
        { id: 'privacy', label: 'Datenschutz', href: '/datenschutz' },
        { id: 'legal', label: 'Rechtliches', href: '/rechtliches' },
        { id: 'imprint', label: 'Impressum', href: '/impressum' },
        { id: 'ai', label: 'KI-Hinweise', href: '/ki-hinweise' },
        { id: 'api', label: 'API', href: '/api/docs' },
        { id: 'developers', label: 'Entwickler', href: '/entwickler' },
        { id: 'sitemap', label: 'Sitemap', href: '/sitemap' },
    ],
};

/** Seiten ohne eigenen Menüpunkt, je Menü-ID. Neue Seiten hier ergänzen, der Test SitemapTest prüft es. */
export function pagesWithoutMenu({ auth, years }: SharedData): Record<string, SitemapPage[]> {
    if (!auth.user) return {};
    return {
        home: [
            { path: '/einstellungen', label: 'Mein Konto', reach: 'link', via: 'Benutzermenü › Mein Konto' },
            { path: '/einstellungen/zwei-faktor', label: 'Zweiter Faktor', reach: 'link', via: 'Mein Konto › Zweiter Faktor' },
        ],
        ...Object.fromEntries(
            years.ledgers.map((l) => [
                `ledger-${l.id}`,
                [
                    {
                        path: '/rechnungskontrolle/{ledger}/konten/{ledgerAccount}',
                        label: 'Konto mit Rechnungen',
                        reach: 'link',
                        via: 'Kostenkontrolle › Konto',
                    },
                    {
                        path: '/rechnungskontrolle/{ledger}/formeln',
                        label: 'Reparierte Formeln',
                        reach: 'link',
                        via: 'Kostenkontrolle › Excel-Vorlage',
                    },
                ] satisfies SitemapPage[],
            ]),
        ),
        ...Object.fromEntries(
            years.budgets.map((b) => [
                `budget-${b.id}`,
                [
                    { path: '/budget/{budget}/konten/{account}', label: 'Konto mit Positionen', reach: 'link', via: 'Budget › Konto' },
                ] satisfies SitemapPage[],
            ]),
        ),
        commitments: [
            { path: '/verpflichtungskredite/{commitment}', label: 'Verpflichtungskredit', reach: 'link', via: 'Verpflichtungskredite › Kredit' },
        ],
    };
}
