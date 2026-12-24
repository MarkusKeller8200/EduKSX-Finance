import AppLayout from '@/layouts/app-layout';
import { PageHeader } from '@eduksx/ui';

/** Informationsseite. Der Inhalt stammt aus dem Repository (resources/content), nie aus Eingaben. */
export default function InfoPage({ title, html }: { title: string; html: string }) {
    return (
        <AppLayout title={title}>
            <PageHeader title={title} />
            <article className="doc" dangerouslySetInnerHTML={{ __html: html }} />
        </AppLayout>
    );
}
