import AppLayout from '@/layouts/app-layout';
import { infoGroup, navGroups, pagesWithoutMenu } from '@/navigation';
import { type SharedData } from '@/types';
import { Badge, Card, CardContent, CardHeader, PageHeader } from '@eduksx/ui';
import { usePage } from '@inertiajs/react';

/** Aufbau aus den Menüdaten. Mit der nächsten Version von EduKSX-UI durch den Baustein `Sitemap` ersetzen. */
export default function SitemapPage() {
    const shared = usePage<SharedData>().props;
    const hidden = pagesWithoutMenu(shared);
    return (
        <AppLayout title="Sitemap">
            <PageHeader title="Sitemap" description="Alle Seiten, die mit dem aktuellen Konto sichtbar sind" />
            <div className="grid grid-cols-1 items-start gap-5 md:grid-cols-2 xl:grid-cols-3">
                {[...navGroups(shared), infoGroup].map((g) => (
                    <Card key={g.id}>
                        <CardHeader title={g.label} />
                        <CardContent>
                            <ul className="grid gap-2 text-sm">
                                {[...(g.href ? [{ id: g.id, label: g.label, href: g.href }] : []), ...(g.items ?? [])].map((entry) => (
                                    <li key={entry.id}>
                                        <a href={entry.href}>{entry.label}</a>
                                        {hidden[entry.id] && (
                                            <ul className="mt-2 grid gap-2 pl-4">
                                                {hidden[entry.id].map((p) => (
                                                    <li key={p.path}>
                                                        {p.path.includes('{') ? p.label : <a href={p.path}>{p.label}</a>}{' '}
                                                        <Badge variant="outline">ohne Menüpunkt</Badge>
                                                        <div className="text-muted-foreground text-xs">Weg: {p.via}</div>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                ))}
            </div>
        </AppLayout>
    );
}
