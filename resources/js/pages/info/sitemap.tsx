import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardHeader, PageHeader } from '@eduksx/ui';

export default function Sitemap({ groups }: { groups: { title: string; pages: { href: string; label: string }[] }[] }) {
    return (
        <AppLayout title="Sitemap">
            <PageHeader title="Sitemap" description="Alle Seiten, die mit dem aktuellen Konto sichtbar sind" />
            <div className="grid grid-cols-1 items-start gap-5 md:grid-cols-2 xl:grid-cols-3">
                {groups.map((g) => (
                    <Card key={g.title}>
                        <CardHeader title={g.title} />
                        <CardContent>
                            <ul className="grid gap-2 text-sm">
                                {g.pages.map((p) => (
                                    <li key={p.href}>
                                        <a href={p.href}>{p.label}</a>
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
