import AppLayout from '@/layouts/app-layout';
import { ApiEndpoint, type HttpMethod, PageHeader } from '@eduksx/ui';

interface Props {
    version: string;
    base: string;
    endpoints: { method: HttpMethod; path: string; summary: string; description: string }[];
}

export default function ApiDocs({ version, base, endpoints }: Props) {
    return (
        <AppLayout title="API">
            <PageHeader title="API" description={`Version ${version}, nur lesend. Zugang mit der Anmeldung dieser Website und dem Recht «Lesen».`} />
            <p className="text-sm">
                Maschinenlesbare Beschreibung: <a href="/api/openapi.json">OpenAPI-Dokument</a>. Beträge sind Ganzzahlen in Rappen.
            </p>
            <div className="grid max-w-4xl gap-3">
                {endpoints.map((e) => (
                    <ApiEndpoint
                        key={`${e.method} ${e.path}`}
                        method={e.method}
                        path={base + e.path}
                        summary={e.summary}
                        description={e.description}
                        permission="finance.read"
                    />
                ))}
            </div>
        </AppLayout>
    );
}
