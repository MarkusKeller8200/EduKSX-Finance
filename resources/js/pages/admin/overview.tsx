import { Facts } from '@/components/finance';
import AppLayout from '@/layouts/app-layout';
import { Badge, Card, CardContent, CardHeader, PageHeader, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@eduksx/ui';

interface Check {
    area: string;
    name: string;
    status: string;
    hint: string;
}

interface Props {
    counts: { label: string; value: number }[];
    system: { version: string; core_version: string; php: string; stage: string | null; has_errors: boolean; checks: Check[] };
}

const STATUS: Record<string, ['success' | 'warning' | 'destructive' | 'outline', string]> = {
    ok: ['success', 'In Ordnung'],
    warning: ['warning', 'Prüfen'],
    error: ['destructive', 'Fehler'],
};

export default function AdminOverview({ counts, system }: Props) {
    return (
        <AppLayout title="Administration" current="admin-overview" breadcrumbs={[{ label: 'Administration' }, { label: 'Übersicht' }]}>
            <PageHeader title="Administration" description="Zahlen und Zustand der Anwendung" />
            <div className="grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                <div className="grid grid-cols-1 gap-5">
                    <Card>
                        <CardHeader title="Bestand" />
                        <CardContent>
                            <Facts items={counts.map((c) => [c.label, c.value.toLocaleString('de-CH')])} />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader title="Version" />
                        <CardContent>
                            <Facts
                                items={[
                                    ['EduKSX-Finance', system.version],
                                    ['EduKSX-Core', system.core_version],
                                    ['PHP', system.php],
                                ]}
                            />
                        </CardContent>
                    </Card>
                </div>
                <Card>
                    <CardHeader
                        title="Systemprüfungen"
                        description={system.has_errors ? 'Mindestens eine Prüfung ist fehlgeschlagen.' : 'Keine Fehler gefunden.'}
                    />
                    <CardContent>
                        <Table scrollLabel="Systemprüfungen">
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Prüfung</TableHead>
                                    <TableHead>Ergebnis</TableHead>
                                    <TableHead>Hinweis</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {system.checks.map((c) => {
                                    const [variant, text] = STATUS[c.status] ?? ['outline', c.status];
                                    return (
                                        <TableRow key={`${c.area} ${c.name}`}>
                                            <TableCell>
                                                {c.name}
                                                <div className="text-muted-foreground text-xs">{c.area}</div>
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant={variant}>{text}</Badge>
                                            </TableCell>
                                            <TableCell>{c.hint}</TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
