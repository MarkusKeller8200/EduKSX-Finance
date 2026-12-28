import AppLayout from '@/layouts/app-layout';
import { infoGroup, navGroups, pagesWithoutMenu } from '@/navigation';
import { type SharedData } from '@/types';
import { buildSitemap, PageHeader, Sitemap } from '@eduksx/ui';
import { usePage } from '@inertiajs/react';

/** Aufbau aus den Menüdaten, siehe `navigation.tsx` */
export default function SitemapPage() {
    const shared = usePage<SharedData>().props;
    return (
        <AppLayout title="Sitemap">
            <PageHeader title="Sitemap" description="Alle Seiten, die mit dem aktuellen Konto sichtbar sind" />
            <Sitemap sections={buildSitemap([...navGroups(shared), infoGroup], pagesWithoutMenu(shared))} />
        </AppLayout>
    );
}
